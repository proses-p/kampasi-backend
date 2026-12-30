<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Notifications\Services\AuditLogService;
use App\Modules\Payments\Http\Requests\UpdatePlatformSettingsRequest;
use App\Modules\Payments\Models\PlatformSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlatformSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        return response()->json(['data' => $this->settingsPayload()]);
    }

    public function toggleFreeMode(
        Request $request,
        AuditLogService $auditLogService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user?->hasRole('admin'), 403);

        DB::transaction(function () use ($auditLogService, $request, $user): void {
            PlatformSetting::query()->firstOrCreate(
                ['key' => 'free_launch_mode'],
                ['value' => 'true', 'group' => 'general'],
            );
            $setting = PlatformSetting::query()
                ->where('key', 'free_launch_mode')
                ->lockForUpdate()
                ->firstOrFail();

            $oldValue = filter_var($setting->value, FILTER_VALIDATE_BOOLEAN);
            $newValue = ! $oldValue;
            $setting->update(['value' => $newValue ? 'true' : 'false']);

            $auditLogService->record(
                $user,
                'platform_settings.free_launch_mode_toggled',
                $setting,
                ['free_launch_mode' => $oldValue],
                ['free_launch_mode' => $newValue],
                $request->ip(),
            );
        });

        return response()->json([
            'message' => 'Free launch mode toggled successfully.',
            'data' => $this->settingsPayload(),
        ]);
    }

    public function update(
        UpdatePlatformSettingsRequest $request,
        AuditLogService $auditLogService,
    ): JsonResponse {
        $attributes = $request->validated();
        if (($attributes['settings'] ?? []) === [] && ($attributes['commission_rates'] ?? []) === []) {
            throw ValidationException::withMessages([
                'settings' => ['Provide at least one setting or commission rate to update.'],
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        $settings = DB::transaction(function () use ($attributes, $auditLogService, $request, $user): array {
            $oldValues = $this->settingsPayload();

            foreach ($attributes['settings'] ?? [] as $key => $value) {
                PlatformSetting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value,
                        'group' => 'general',
                    ],
                );
            }

            foreach ($attributes['commission_rates'] ?? [] as $key => $value) {
                PlatformSetting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => (string) $value, 'group' => 'commission_rates'],
                );
            }

            $newValues = $this->settingsPayload();
            $auditLogService->record(
                $user,
                'platform_settings.updated',
                null,
                $oldValues,
                $newValues,
                $request->ip(),
            );

            return $newValues;
        });

        return response()->json([
            'message' => 'Platform settings updated successfully.',
            'data' => $settings,
        ]);
    }

    /**
     * @return array{
     *     settings: array<string, string|bool|null>,
     *     commission_rates: array<string, string|float>,
     *     free_launch_mode: bool
     * }
     */
    private function settingsPayload(): array
    {
        $settings = PlatformSetting::query()->pluck('value', 'key')->all();
        $commissionRates = config('kampasi.commissions', []);

        foreach ($commissionRates as $key => $fallback) {
            $commissionRates[$key] = $settings[$key] ?? $fallback;
        }

        $freeLaunchMode = PlatformSetting::freeLaunchModeEnabled();
        $settings['free_launch_mode'] = $freeLaunchMode;

        return [
            'settings' => $settings,
            'commission_rates' => $commissionRates,
            'free_launch_mode' => $freeLaunchMode,
        ];
    }
}
