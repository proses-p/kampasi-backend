<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Requests\AdminUserIndexRequest;
use App\Modules\Identity\Http\Requests\UpdateUserRolesRequest;
use App\Modules\Identity\Models\Role;
use App\Modules\Notifications\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminUserController extends Controller
{
    public function index(AdminUserIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $users = User::query()
            ->with([
                'roles:id,name,label',
                'studentProfile.university:id,name,short_name',
                'studentProfile.programme:id,name,code',
            ])
            ->when(isset($filters['search']), function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($userQuery) use ($search): void {
                    $userQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 50);

        return response()->json($users);
    }

    public function updateRoles(
        UpdateUserRolesRequest $request,
        User $user,
        AuditLogService $auditLogService,
    ): JsonResponse {
        $roleNames = array_values(array_unique($request->validated('roles')));
        $updatedUser = DB::transaction(function () use ($request, $user, $roleNames, $auditLogService): User {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $oldRoleNames = $lockedUser->roles()->orderBy('name')->pluck('name')->all();
            $willKeepAdmin = in_array('admin', $roleNames, true);

            if ((int) $lockedUser->id === (int) $request->user()->id && ! $willKeepAdmin) {
                abort(422, 'You cannot remove your own administrator role.');
            }

            $adminRole = Role::query()->where('name', 'admin')->lockForUpdate()->firstOrFail();
            if (in_array('admin', $oldRoleNames, true) && ! $willKeepAdmin && $adminRole->users()->count() <= 1) {
                abort(422, 'The platform must retain at least one administrator.');
            }

            $roles = Role::query()->whereIn('name', $roleNames)->orderBy('name')->get();
            $lockedUser->roles()->sync($roles->modelKeys());
            $newRoleNames = $roles->pluck('name')->sort()->values()->all();

            $auditLogService->record(
                $request->user(),
                'identity.user_roles_updated',
                $lockedUser,
                ['roles' => $oldRoleNames],
                ['roles' => $newRoleNames],
                $request->ip(),
            );

            return $lockedUser->load([
                'roles:id,name,label',
                'studentProfile.university:id,name,short_name',
                'studentProfile.programme:id,name,code',
            ]);
        });

        return response()->json([
            'message' => 'User roles updated.',
            'data' => $updatedUser,
        ]);
    }
}
