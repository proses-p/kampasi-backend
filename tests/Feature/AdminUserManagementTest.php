<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Database\Seeders\RolesSeeder;
use App\Modules\Identity\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_search_users_with_roles_and_update_role_assignments(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create(['name' => 'Platform Admin']);
        $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());
        $student = User::factory()->create([
            'name' => 'Asha Student',
            'email' => 'asha@example.test',
        ]);
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/users?search=Asha&per_page=10')
            ->assertOk()
            ->assertJsonPath('data.0.email', 'asha@example.test')
            ->assertJsonPath('data.0.roles.0.name', 'student');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$student->id}/roles", [
                'roles' => ['contributor', 'designer'],
            ])
            ->assertOk()
            ->assertJsonPath('data.roles.0.name', 'contributor')
            ->assertJsonPath('data.roles.1.name', 'designer');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'identity.user_roles_updated',
            'auditable_type' => User::class,
            'auditable_id' => $student->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_non_admin_cannot_list_or_change_user_roles(): void
    {
        $this->seed(RolesSeeder::class);
        $studentRole = Role::query()->where('name', 'student')->firstOrFail();
        $student = User::factory()->create();
        $student->roles()->attach($studentRole);
        $otherUser = User::factory()->create();

        $this->actingAs($student)
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();

        $this->actingAs($student)
            ->patchJson("/api/v1/admin/users/{$otherUser->id}/roles", [
                'roles' => ['student'],
            ])
            ->assertForbidden();
    }

    public function test_admin_cannot_remove_their_own_admin_role(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$admin->id}/roles", [
                'roles' => ['student'],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You cannot remove your own administrator role.');

        $this->assertTrue($admin->fresh()->hasRole('admin'));
    }

    public function test_admin_role_updates_reject_unknown_roles(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$user->id}/roles", [
                'roles' => ['superuser'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['roles.0']);
    }
}
