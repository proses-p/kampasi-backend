<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AcademicLibrary\Database\Seeders\MaterialCategorySeeder;
use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use App\Modules\AcademicLibrary\Models\MaterialCategory;
use App\Modules\Identity\Database\Seeders\RolesSeeder;
use App\Modules\Identity\Models\Role;
use App\Modules\Payments\Database\Seeders\PlatformSettingsSeeder;
use App\Modules\Payments\Models\PlatformSetting;
use App\Modules\Universities\Database\Seeders\MzumbeSeeder;
use App\Modules\Universities\Models\Course;
use App\Modules\Universities\Models\Programme;
use App\Modules\Universities\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AcademicLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_contributor_uploads_are_moderated_then_students_can_download_and_favorite(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class, MaterialCategorySeeder::class]);
        Storage::fake('local');

        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $programme = $university->programmes()->where('code', 'ITS')->firstOrFail();
        $course = $programme->courses()->where('code', 'ITS101')->firstOrFail();
        $category = MaterialCategory::query()->where('slug', 'lecture-notes')->firstOrFail();
        $contributor = User::factory()->create();
        $contributor->roles()->attach(Role::query()->where('name', 'contributor')->firstOrFail());

        $upload = $this->actingAs($contributor)->post('/api/v1/library/materials', [
            'university_id' => $university->id,
            'programme_id' => $programme->id,
            'course_id' => $course->id,
            'category_id' => $category->id,
            'title' => 'Introduction lecture notes',
            'academic_year' => '2025/2026',
            'file' => UploadedFile::fake()->createWithContent('lecture-notes.pdf', 'example pdf bytes'),
        ]);

        $upload->assertCreated()->assertJsonPath('data.status', AcademicMaterial::STATUS_PENDING);
        $materialId = $upload->json('data.id');
        $material = AcademicMaterial::query()->findOrFail($materialId);
        Storage::disk('local')->assertExists($material->file_path);
        $this->assertDatabaseHas('academic_materials', [
            'id' => $materialId,
            'uploaded_by' => $contributor->id,
            'status' => AcademicMaterial::STATUS_PENDING,
        ]);

        $this->getJson('/api/v1/library/materials')
            ->assertOk()
            ->assertJsonMissing(['id' => $materialId]);

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $this->actingAs($admin)
            ->patchJson("/api/v1/library/admin/materials/{$materialId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', AcademicMaterial::STATUS_APPROVED);

        $adminUpload = $this->actingAs($admin)->post('/api/v1/library/materials', [
            'university_id' => $university->id,
            'programme_id' => $programme->id,
            'course_id' => $course->id,
            'category_id' => $category->id,
            'title' => 'Administrator reference document',
            'file' => UploadedFile::fake()->createWithContent('admin-reference.pdf', '%PDF-1.4'),
        ]);
        $adminUpload->assertCreated()->assertJsonPath('data.status', AcademicMaterial::STATUS_APPROVED);
        $this->assertDatabaseHas('academic_materials', [
            'id' => $adminUpload->json('data.id'),
            'approved_by' => $admin->id,
        ]);

        $student = User::factory()->create();
        $student->studentProfile()->create([
            'university_id' => $university->id,
            'programme_id' => $programme->id,
        ]);

        $this->actingAs($student)
            ->getJson("/api/v1/library/materials/{$materialId}")
            ->assertOk()
            ->assertJsonMissingPath('data.file_path')
            ->assertJsonPath('data.category.slug', 'lecture-notes');

        $this->actingAs($student)
            ->get("/api/v1/library/materials/{$materialId}/download")
            ->assertOk();

        $this->assertDatabaseHas('material_downloads', [
            'material_id' => $materialId,
            'user_id' => $student->id,
        ]);
        $this->assertSame(1, $material->fresh()->downloads_count);

        $this->actingAs($student)
            ->postJson("/api/v1/library/materials/{$materialId}/favorite")
            ->assertOk()
            ->assertJsonPath('favorited', true);
        $this->getJson('/api/v1/library/favorites')
            ->assertOk()
            ->assertJsonPath('data.0.id', $materialId);
    }

    public function test_premium_material_download_requires_an_active_premium_profile_or_privileged_role(): void
    {
        $this->seed([
            RolesSeeder::class,
            MzumbeSeeder::class,
            MaterialCategorySeeder::class,
            PlatformSettingsSeeder::class,
        ]);
        Storage::fake('local');

        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $programme = $university->programmes()->where('code', 'ITS')->firstOrFail();
        $course = $programme->courses()->where('code', 'ITS101')->firstOrFail();
        $category = MaterialCategory::query()->where('slug', 'lecture-notes')->firstOrFail();
        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $filePath = 'academic_materials/premium-notes.pdf';
        Storage::disk('local')->put($filePath, 'private premium content');

        $material = AcademicMaterial::query()->create([
            'university_id' => $university->id,
            'programme_id' => $programme->id,
            'course_id' => $course->id,
            'category_id' => $category->id,
            'uploaded_by' => $admin->id,
            'title' => 'Premium notes',
            'file_path' => $filePath,
            'file_name' => 'premium-notes.pdf',
            'file_type' => 'pdf',
            'file_size' => 24,
            'is_premium' => true,
            'status' => AcademicMaterial::STATUS_APPROVED,
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        $student = User::factory()->create();
        $profile = $student->studentProfile()->create([
            'university_id' => $university->id,
            'programme_id' => $programme->id,
            'is_premium' => false,
        ]);

        $this->actingAs($student)
            ->get("/api/v1/library/materials/{$material->id}/download")
            ->assertOk();
        $this->assertDatabaseCount('material_downloads', 1);

        PlatformSetting::query()
            ->where('key', 'free_launch_mode')
            ->update(['value' => 'false']);

        $this->actingAs($student->fresh())
            ->get("/api/v1/library/materials/{$material->id}/download")
            ->assertForbidden();
        $this->assertDatabaseCount('material_downloads', 1);

        $profile->update([
            'is_premium' => true,
            'premium_expires_at' => now()->addDay(),
        ]);

        $this->actingAs($student->fresh())
            ->get("/api/v1/library/materials/{$material->id}/download")
            ->assertOk();
        $this->assertDatabaseCount('material_downloads', 2);
    }

    public function test_material_index_filters_by_course_year_and_auto_matches_student_programme(): void
    {
        $this->seed([
            RolesSeeder::class,
            MzumbeSeeder::class,
            MaterialCategorySeeder::class,
        ]);

        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $its = Programme::query()->where('university_id', $university->id)->where('code', 'ITS')->firstOrFail();
        $bba = Programme::query()->where('university_id', $university->id)->where('code', 'BBA')->firstOrFail();
        $itsYearOne = $its->courses()->where('year_of_study', 1)->firstOrFail();
        $itsYearTwo = $its->courses()->where('year_of_study', 2)->firstOrFail();
        $bbaYearTwo = $bba->courses()->where('year_of_study', 2)->firstOrFail();
        $category = MaterialCategory::query()->where('slug', 'lecture-notes')->firstOrFail();
        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();

        $yearOneMaterial = $this->createApprovedMaterial($admin, $university, $its, $itsYearOne, $category, 'ITS year one');
        $matchedMaterial = $this->createApprovedMaterial($admin, $university, $its, $itsYearTwo, $category, 'ITS year two');
        $otherProgrammeMaterial = $this->createApprovedMaterial($admin, $university, $bba, $bbaYearTwo, $category, 'BBA year two');
        $this->createApprovedMaterial($admin, $university, $its, $bbaYearTwo, $category, 'Mismatched programme course');

        $student = User::factory()->create();
        $student->studentProfile()->create([
            'university_id' => $university->id,
            'programme_id' => $its->id,
            'year_of_study' => 2,
        ]);

        $this->getJson('/api/v1/library/materials?year_of_study=2')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['id' => $matchedMaterial->id])
            ->assertJsonFragment(['id' => $otherProgrammeMaterial->id])
            ->assertJsonMissing(['title' => $yearOneMaterial->title]);

        $this->actingAs($student)
            ->getJson('/api/v1/library/materials?auto_match=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchedMaterial->id);

        foreach (['true', 'false', '1', '0', ''] as $autoMatch) {
            $this->actingAs($student)
                ->getJson('/api/v1/library/materials?auto_match='.urlencode($autoMatch))
                ->assertOk();
        }

        $this->actingAs($student)
            ->getJson('/api/v1/library/materials')
            ->assertOk();
    }

    private function createApprovedMaterial(
        User $admin,
        University $university,
        Programme $programme,
        Course $course,
        MaterialCategory $category,
        string $title,
    ): AcademicMaterial {
        return AcademicMaterial::query()->create([
            'university_id' => $university->id,
            'programme_id' => $programme->id,
            'course_id' => $course->id,
            'category_id' => $category->id,
            'uploaded_by' => $admin->id,
            'title' => $title,
            'file_path' => "academic_materials/{$title}.pdf",
            'file_name' => "{$title}.pdf",
            'file_type' => 'pdf',
            'file_size' => 16,
            'is_premium' => false,
            'status' => AcademicMaterial::STATUS_APPROVED,
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);
    }
}
