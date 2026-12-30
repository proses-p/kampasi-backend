<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Http\Requests\AdminAuditLogRequest;
use App\Modules\Notifications\Models\AuditLog;
use Illuminate\Http\JsonResponse;

class AdminAuditLogController extends Controller
{
    public function index(AdminAuditLogRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $logs = AuditLog::query()
            ->with('user:id,name,email')
            ->when(isset($filters['action']), fn ($query) => $query->where('action', $filters['action']))
            ->when(isset($filters['user_id']), fn ($query) => $query->where('user_id', $filters['user_id']))
            ->latest('created_at')
            ->paginate($filters['per_page'] ?? 50);

        return response()->json($logs);
    }
}
