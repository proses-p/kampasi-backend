<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Services\RegistrationService;
use App\Modules\Payments\Models\PlatformSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegistrationService $registrationService): JsonResponse
    {
        $attributes = $request->validated();

        return DB::transaction(function () use ($attributes, $registrationService): JsonResponse {
            $user = $registrationService->register($attributes);
            $user->load([
                'roles',
                'studentProfile.university',
                'studentProfile.programme',
                'vendorProfile.university',
            ]);
            $token = $user->createToken('auth-token')->plainTextToken;

            return response()->json([
                'message' => 'Registration successful.',
                'token' => $token,
                'user' => $user,
            ], 201);
        });
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $login = $request->string('login')->toString();
        $user = User::query()
            ->where('email', $login)
            ->orWhere('phone', $login)
            ->first();

        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            return response()->json([
                'message' => 'The provided credentials are incorrect.',
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'This account is inactive.',
            ], 403);
        }

        $user->load(['roles', 'studentProfile.university', 'studentProfile.programme']);
        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'message' => 'Login successful.',
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load([
            'roles',
            'studentProfile.university',
            'studentProfile.programme',
            'vendorProfile.university',
        ]);

        return response()->json([
            'user' => $user,
            'free_launch_mode' => PlatformSetting::freeLaunchModeEnabled(),
        ]);
    }

    public function ping(): JsonResponse
    {
        return response()->json([
            'status' => 'alive',
            'expires_in_minutes' => config('kampasi.session_inactivity_minutes', 30),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            return response()->json([
                'message' => 'No revocable access token is associated with this request.',
            ], 400);
        }

        $token->delete();

        return response()->json(['message' => 'Logout successful.']);
    }
}
