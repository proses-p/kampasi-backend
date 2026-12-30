<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Models\PlatformNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userNotifications = $request->user()->platformNotifications();
        $unreadCount = $request->user()->platformNotifications()->whereNull('read_at')->count();
        $notifications = $userNotifications->latest()->paginate(20);

        return response()->json([
            'unread_count' => $unreadCount,
            'data' => $notifications,
        ]);
    }

    public function markRead(Request $request, PlatformNotification $notification): JsonResponse
    {
        $ownedNotification = $request->user()->platformNotifications()->findOrFail($notification->id);
        if ($ownedNotification->read_at === null) {
            $ownedNotification->update(['read_at' => now()]);
        }

        return response()->json([
            'message' => 'Notification marked as read.',
            'data' => $ownedNotification->fresh(),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $request->user()->platformNotifications()
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'message' => 'Notifications marked as read.',
            'updated_count' => $updated,
        ]);
    }
}
