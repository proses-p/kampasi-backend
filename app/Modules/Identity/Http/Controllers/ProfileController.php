<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Requests\UpdatePasswordRequest;
use App\Modules\Identity\Http\Requests\UpdateProfileRequest;
use App\Modules\Notifications\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request, AuditLogService $auditLogService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $attributes = $request->validated();

        DB::transaction(function () use ($attributes, $auditLogService, $request, $user): void {
            $oldValues = [
                'user' => Arr::only($user->getAttributes(), ['name', 'phone']),
                'student_profile' => $user->studentProfile === null
                    ? null
                    : Arr::only($user->studentProfile->getAttributes(), [
                        'university_id',
                        'programme_id',
                        'registration_number',
                        'year_of_study',
                    ]),
            ];

            $user->update(Arr::only($attributes, ['name', 'phone']));
            $profile = $user->studentProfile;
            if ($profile !== null) {
                $profileAttributes = Arr::only($attributes, [
                    'university_id',
                    'programme_id',
                    'registration_number',
                    'year_of_study',
                ]);
                if (
                    isset($attributes['university_id'])
                    && (int) $attributes['university_id'] !== (int) $profile->university_id
                    && ! array_key_exists('programme_id', $attributes)
                ) {
                    $profileAttributes['programme_id'] = null;
                }
                $profile->update($profileAttributes);
            }

            $auditLogService->record(
                $user,
                'identity.profile_updated',
                $user,
                $oldValues,
                [
                    'user' => Arr::only($attributes, ['name', 'phone']),
                    'student_profile' => $profile === null
                        ? null
                        : Arr::only($profile->fresh()->getAttributes(), [
                            'university_id',
                            'programme_id',
                            'registration_number',
                            'year_of_study',
                        ]),
                ],
                $request->ip(),
            );
        });

        $user->load(['roles', 'studentProfile.university', 'studentProfile.programme']);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user' => $user,
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $attributes = $request->validated();

        if (! Hash::check($attributes['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $currentToken = $user->currentAccessToken();
        $currentTokenId = $currentToken instanceof PersonalAccessToken
            ? $currentToken->getKey()
            : null;

        DB::transaction(function () use ($attributes, $currentTokenId, $user): void {
            $user->update(['password' => Hash::make($attributes['password'])]);
            $tokens = $user->tokens();
            if ($currentTokenId !== null) {
                $tokens->where('id', '!=', $currentTokenId);
            }
            $tokens->delete();
        });

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function sessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentToken = $user->currentAccessToken();
        $currentTokenId = $currentToken instanceof PersonalAccessToken
            ? (string) $currentToken->getKey()
            : null;

        $sessions = $user->tokens()
            ->orderByDesc('id')
            ->get(['id', 'name', 'last_used_at', 'created_at'])
            ->map(static fn (PersonalAccessToken $token): array => [
                'id' => $token->getKey(),
                'name' => $token->name,
                'last_used_at' => $token->last_used_at,
                'created_at' => $token->created_at,
                'is_current' => $currentTokenId !== null
                    && (string) $token->getKey() === $currentTokenId,
            ]);

        return response()->json(['data' => $sessions]);
    }

    public function logoutOtherSessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentToken = $user->currentAccessToken();

        if (! $currentToken instanceof PersonalAccessToken) {
            return response()->json([
                'message' => 'No revocable access token is associated with this request.',
            ], 400);
        }

        $deleted = $user->tokens()
            ->where('id', '!=', $currentToken->getKey())
            ->delete();

        return response()->json([
            'message' => 'Other sessions have been logged out.',
            'revoked_count' => $deleted,
        ]);
    }
}
