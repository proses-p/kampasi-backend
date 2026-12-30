<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'group',
    ];

    public static function freeLaunchModeEnabled(): bool
    {
        $value = static::query()->where('key', 'free_launch_mode')->value('value');

        return $value === null || filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
