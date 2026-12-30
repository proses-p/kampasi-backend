<?php

declare(strict_types=1);

namespace App\Modules\Payments\Database\Seeders;

use App\Modules\Payments\Models\PlatformSetting;
use Illuminate\Database\Seeder;

class PlatformSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'premium_monthly_price' => '3000',
            'support_phone' => '+255700000000',
            'support_email' => 'support@kampasi.co.tz',
            'maintenance_mode' => 'false',
            'free_launch_mode' => 'true',
        ] as $key => $value) {
            PlatformSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'group' => 'general'],
            );
        }

        foreach (config('kampasi.commissions', []) as $key => $value) {
            PlatformSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => (string) $value, 'group' => 'commission_rates'],
            );
        }
    }
}
