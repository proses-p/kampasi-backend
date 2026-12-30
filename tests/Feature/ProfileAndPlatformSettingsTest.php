<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Database\Seeders\RolesSeeder;
use App\Modules\Identity\Models\Role;
use App\Modules\Notifications\Models\AuditLog;
use App\Modules\Payments\Database\Seeders\PlatformSettingsSeeder;
use App\Modules\Universities\Database\Seeders\MzumbeSeeder;
use App\Modules\Universities\Models\Programme;
use App\Modules\Universities\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileAndPlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_updates_user_and_student_profile_with_audit_log(): void
    {
        $this->seedPlatform();
        $user = User::factory()->create(['phone' => '+255700000001']);
        $user->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $programme = Programme::query()->where('university_id', $university->id)->firstOrFail();
        $user->studentProfile()->create([
            'university_id' => $university->id,
            'programme_id' => $programme->id,
        ]);
        $token = $user->createToken('profile-test')->plainTextToken;

        $this->withToken($token)->patchJson('/api/v1/auth/profile', [
            'name' => 'Updated Student',
            'phone' => '+255700000002',
            'university_id' => $university->id,
            'programme_id' => $programme->id,
            'registration_number' => 'REG-2026-001',
            'year_of_study' => 3,
        ])->assertOk()
            ->assertJsonPath('user.name', 'Updated Student')
            ->assertJsonPath('user.phone', '+255700000002')
            ->assertJsonPath('user.student_profile.university.id', $university->id)
            ->assertJsonPath('user.student_profile.programme.id', $programme->id)
            ->assertJsonPath('user.student_profile.year_of_study', 3);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'identity.profile_updated',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
        ]);

        $this->withToken($token)->patchJson('/api/v1/auth/profile', [
            'name' => 'Still Updated',
            'phone' => '+255700000002',
            'year_of_study' => 6,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['year_of_study']);
    }

    public function test_student_profile_tracks_october_academic_year_progression(): void
    {
        $this->seedPlatform();
        $user = User::factory()->create();
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $programme = Programme::query()->where('university_id', $university->id)->firstOrFail();

        Carbon::setTestNow('2026-09-30 12:00:00');
        $profile = $user->studentProfile()->create([
            'university_id' => $university->id,
            'programme_id' => $programme->id,
            'year_of_study' => 2,
        ]);

        $this->assertSame(2024, $profile->intake_academic_start_year);
        $this->assertSame(2, $profile->current_year_of_study);
        $this->assertSame(2, $profile->toArray()['current_year_of_study']);

        Carbon::setTestNow('2026-10-01 00:00:00');
        $this->assertSame(3, $profile->fresh()->current_year_of_study);

        Carbon::setTestNow('2027-10-01 00:00:00');
        $this->assertSame(3, $profile->fresh()->current_year_of_study);

        $profile->update(['year_of_study' => 1]);
        $this->assertSame(2027, $profile->fresh()->intake_academic_start_year);
        $this->assertSame(1, $profile->fresh()->current_year_of_study);

        Carbon::setTestNow();
    }

    public function test_password_change_keeps_current_token_and_revokes_other_sessions(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['password' => Hash::make('current-password')])->save();
        $currentToken = $user->createToken('current-device');
        $otherToken = $user->createToken('other-device');

        $this->withToken($currentToken->plainTextToken)
            ->getJson('/api/v1/auth/sessions')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'other-device')
            ->assertJsonPath('data.0.is_current', false)
            ->assertJsonPath('data.1.name', 'current-device')
            ->assertJsonPath('data.1.is_current', true);

        $this->withToken($currentToken->plainTextToken)
            ->patchJson('/api/v1/auth/password', [
                'current_password' => 'current-password',
                'password' => 'new-secure-password',
                'password_confirmation' => 'new-secure-password',
            ])->assertOk();

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherToken->accessToken->id]);
        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));

        $thirdToken = $user->createToken('third-device');
        $this->withToken($currentToken->plainTextToken)
            ->postJson('/api/v1/auth/sessions/logout-others')
            ->assertOk()
            ->assertJsonPath('revoked_count', 1);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $thirdToken->accessToken->id]);
    }

    public function test_only_admins_can_read_or_update_settings_and_updates_are_audited(): void
    {
        $this->seedPlatform();
        $contributor = User::factory()->create();
        $contributor->roles()->attach(Role::query()->where('name', 'contributor')->firstOrFail());

        $this->actingAs($contributor)
            ->getJson('/api/v1/admin/settings')
            ->assertForbidden();
        $this->patchJson('/api/v1/admin/settings', [
            'settings' => ['premium_monthly_price' => 4000],
        ])->assertForbidden();

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $this->actingAs($admin)
            ->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.settings.premium_monthly_price', '3000')
            ->assertJsonPath('data.commission_rates.food_marketplace', '10')
            ->assertJsonPath('data.free_launch_mode', true)
            ->assertJsonPath('data.settings.free_launch_mode', true);

        $this->patchJson('/api/v1/admin/settings', [
            'settings' => [
                'premium_monthly_price' => 4200,
                'maintenance_mode' => true,
            ],
            'commission_rates' => ['food_marketplace' => 7.5],
        ])->assertOk()
            ->assertJsonPath('data.settings.premium_monthly_price', '4200')
            ->assertJsonPath('data.settings.maintenance_mode', 'true')
            ->assertJsonPath('data.commission_rates.food_marketplace', '7.5');

        $this->assertDatabaseHas('platform_settings', [
            'key' => 'premium_monthly_price',
            'value' => '4200',
        ]);
        $this->assertDatabaseHas('platform_settings', [
            'key' => 'food_marketplace',
            'value' => '7.5',
            'group' => 'commission_rates',
        ]);
        $this->assertSame(
            'platform_settings.updated',
            AuditLog::query()->latest('id')->value('action'),
        );
    }

    public function test_admin_can_toggle_free_launch_mode_and_auth_me_exposes_it(): void
    {
        $this->seedPlatform();
        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $contributor = User::factory()->create();
        $contributor->roles()->attach(Role::query()->where('name', 'contributor')->firstOrFail());

        $this->postJson('/api/v1/admin/settings/toggle-free-mode')
            ->assertUnauthorized();
        $this->actingAs($contributor)
            ->postJson('/api/v1/admin/settings/toggle-free-mode')
            ->assertForbidden();

        $this->actingAs($admin)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('free_launch_mode', true);

        $this->postJson('/api/v1/admin/settings/toggle-free-mode')
            ->assertOk()
            ->assertJsonPath('data.free_launch_mode', false);

        $this->assertDatabaseHas('platform_settings', [
            'key' => 'free_launch_mode',
            'value' => 'false',
        ]);
        $this->actingAs($admin)
            ->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.free_launch_mode', false)
            ->assertJsonPath('data.settings.free_launch_mode', false);
        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('free_launch_mode', false);

        $auditLog = AuditLog::query()
            ->where('action', 'platform_settings.free_launch_mode_toggled')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(['free_launch_mode' => true], $auditLog->old_values);
        $this->assertSame(['free_launch_mode' => false], $auditLog->new_values);
        $this->assertSame($admin->id, $auditLog->user_id);

        $this->postJson('/api/v1/admin/settings/toggle-free-mode')
            ->assertOk()
            ->assertJsonPath('data.free_launch_mode', true);
    }

    private function seedPlatform(): void
    {
        $this->seed([
            RolesSeeder::class,
            MzumbeSeeder::class,
            PlatformSettingsSeeder::class,
        ]);
    }
}
