<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Models\User;
use App\Modules\Notifications\Models\PlatformNotification;

class NotificationService
{
    /**
     * @param  array<string, mixed>|null  $data
     */
    public function notify(
        User $user,
        string $title,
        string $body,
        string $type,
        ?array $data = null,
    ): PlatformNotification {
        return $user->platformNotifications()->create([
            'title' => $title,
            'body' => $body,
            'type' => $type,
            'data' => $data,
        ]);
    }
}
