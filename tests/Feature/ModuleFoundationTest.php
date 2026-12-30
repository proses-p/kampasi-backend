<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Database\Seeders\RolesSeeder;
use App\Modules\Identity\Models\Role;
use App\Modules\Universities\Database\Seeders\MzumbeSeeder;
use App\Modules\Universities\Models\Course;
use App\Modules\Universities\Models\Programme;
use App\Modules\Universities\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ModuleFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_register_login_and_revoke_their_token(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class]);
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $programme = $university->programmes()->where('code', 'ITS')->firstOrFail();

        $registration = $this->postJson('/api/v1/auth/register', [
            'name' => 'Asha Student',
            'email' => 'asha@example.test',
            'phone' => '+255700000001',
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
            'university_id' => $university->id,
            'programme_id' => $programme->id,
            'year_of_study' => 1,
        ]);

        $registration->assertCreated()
            ->assertJsonPath('user.roles.0.name', 'student')
            ->assertJsonPath('user.student_profile.university.id', $university->id)
            ->assertJsonStructure(['token', 'user']);

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => '+255700000001',
            'password' => 'secure-password',
        ]);

        $login->assertOk()->assertJsonPath('user.email', 'asha@example.test');
        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.student_profile.programme.code', 'ITS');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'token' => hash('sha256', $token),
        ]);

        $this->assertDatabaseHas('users', [
            'email' => 'asha@example.test',
            'is_active' => true,
        ]);
        $this->assertSame(1, User::query()->where('email', 'asha@example.test')->firstOrFail()->roles()->count());
    }

    public function test_vendor_can_self_register_without_student_academic_fields(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class]);
        $university = University::query()->where('short_name', 'MU')->firstOrFail();

        $response = $this->postJson('/api/v1/auth/register', [
            'account_type' => 'vendor',
            'name' => 'Neema Vendor',
            'email' => 'neema.vendor@example.test',
            'phone' => '+255700000009',
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
            'university_id' => $university->id,
            'business_name' => 'Neema Campus Kitchen',
            'location_on_campus' => 'Main campus',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['token', 'user'])
            ->assertJsonPath('user.roles.0.name', 'vendor')
            ->assertJsonPath('user.student_profile', null)
            ->assertJsonPath('user.vendor_profile.business_name', 'Neema Campus Kitchen')
            ->assertJsonPath('user.vendor_profile.university.id', $university->id)
            ->assertJsonPath('user.vendor_profile.is_verified', false)
            ->assertJsonPath('user.vendor_profile.is_open', true)
            ->assertJsonPath('user.vendor_profile.contact_phone', '+255700000009');

        $this->assertDatabaseHas('vendors', [
            'user_id' => $response->json('user.id'),
            'university_id' => $university->id,
            'business_name' => 'Neema Campus Kitchen',
            'location_on_campus' => 'Main campus',
            'contact_phone' => '+255700000009',
            'is_verified' => false,
            'is_open' => true,
        ]);
    }

    public function test_university_browse_endpoints_return_active_data_and_apply_course_filters(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class]);
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $programme = $university->programmes()->where('code', 'ITS')->firstOrFail();

        $this->getJson('/api/v1/universities')
            ->assertOk()
            ->assertJsonPath('data.0.short_name', 'MU');

        $this->getJson("/api/v1/universities/{$university->id}/programmes")
            ->assertOk()
            ->assertJsonFragment(['code' => 'BBA']);

        $this->getJson("/api/v1/programmes/{$programme->id}/courses?year_of_study=1&semester=2")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'ITS102');
    }

    public function test_contributor_submissions_stay_private_until_admin_approval(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class]);
        $contributor = User::factory()->create();
        $contributor->roles()->attach(Role::query()->where('name', 'contributor')->firstOrFail());
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $programme = $university->programmes()->where('code', 'ITS')->firstOrFail();

        $submittedUniversity = $this->actingAs($contributor)
            ->postJson('/api/v1/universities', [
                'name' => 'Contributor University',
                'short_name' => 'CU',
                'location' => 'Dodoma',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', University::STATUS_PENDING);
        $universityId = $submittedUniversity->json('data.id');

        $submittedProgramme = $this->postJson("/api/v1/universities/{$university->id}/programmes", [
            'name' => 'Pending Programme',
            'code' => 'PEND',
        ])->assertCreated()->assertJsonPath('data.status', Programme::STATUS_PENDING);
        $programmeId = $submittedProgramme->json('data.id');

        $submittedCourse = $this->postJson("/api/v1/programmes/{$programme->id}/courses", [
            'name' => 'Pending Course',
            'code' => 'PEND101',
            'year_of_study' => 1,
            'semester' => 1,
        ])->assertCreated()->assertJsonPath('data.status', Course::STATUS_PENDING);
        $courseId = $submittedCourse->json('data.id');

        $this->getJson('/api/v1/universities')
            ->assertOk()
            ->assertJsonMissing(['id' => $universityId]);
        $this->getJson("/api/v1/universities/{$university->id}/programmes")
            ->assertOk()
            ->assertJsonMissing(['id' => $programmeId]);
        $this->getJson("/api/v1/programmes/{$programme->id}/courses")
            ->assertOk()
            ->assertJsonMissing(['id' => $courseId]);

        $this->getJson('/api/v1/contributor/my-entries')
            ->assertOk()
            ->assertJsonPath('data.universities.0.status', University::STATUS_PENDING)
            ->assertJsonPath('data.programmes.0.status', Programme::STATUS_PENDING)
            ->assertJsonPath('data.courses.0.status', Course::STATUS_PENDING);

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $this->actingAs($admin)
            ->getJson('/api/v1/admin/pending-approvals')
            ->assertOk()
            ->assertJsonPath('counts.universities', 1)
            ->assertJsonPath('counts.programmes', 1)
            ->assertJsonPath('counts.courses', 1);
        $this->actingAs($contributor)
            ->getJson('/api/v1/admin/pending-approvals')
            ->assertForbidden();
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/universities/{$universityId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', University::STATUS_APPROVED);
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/programmes/{$programmeId}/reject", [
                'rejection_reason' => 'Please confirm the approved programme code.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Programme::STATUS_REJECTED)
            ->assertJsonPath('data.rejection_reason', 'Please confirm the approved programme code.');
    }

    public function test_login_rejects_bad_credentials_and_inactive_accounts(): void
    {
        User::factory()->create([
            'email' => 'inactive@example.test',
            'password' => Hash::make('secure-password'),
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'inactive@example.test',
            'password' => 'wrong-password',
        ])->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'login' => 'inactive@example.test',
            'password' => 'secure-password',
        ])->assertForbidden();
    }
}
