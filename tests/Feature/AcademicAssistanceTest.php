<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AcademicAssistance\Database\Seeders\AcademicServiceSeeder;
use App\Modules\AcademicAssistance\Models\AcademicService;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\Identity\Database\Seeders\RolesSeeder;
use App\Modules\Identity\Models\Role;
use App\Modules\Universities\Database\Seeders\MzumbeSeeder;
use App\Modules\Universities\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AcademicAssistanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_expert_quotation_delivery_revision_and_completion_lifecycle(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class, AcademicServiceSeeder::class]);
        Storage::fake('local');

        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $service = AcademicService::query()->where('slug', 'research-proposal-guidance')->firstOrFail();

        $this->getJson('/api/v1/assistance/services')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'research-proposal-guidance']);

        $submission = $this->actingAs($student)->post('/api/v1/assistance/requests', [
            'university_id' => $university->id,
            'service_id' => $service->id,
            'title' => 'Research proposal support',
            'instructions' => 'Please review the methodology and objectives.',
            'attachments' => [
                UploadedFile::fake()->createWithContent('proposal.pdf', '%PDF-1.4 proposal content'),
            ],
        ]);
        $submission->assertCreated()
            ->assertJsonPath('data.status', ServiceRequest::STATUS_SUBMITTED)
            ->assertJsonPath('data.attachments.0.file_name', 'proposal.pdf')
            ->assertJsonMissingPath('data.attachments.0.file_path');

        $requestId = $submission->json('data.id');
        $request = ServiceRequest::query()->findOrFail($requestId);
        $this->assertMatchesRegularExpression('/^KMP-ACA-\d{8,}$/', $request->reference_code);
        Storage::disk('local')->assertExists($request->attachments()->firstOrFail()->file_path);

        $outsider = User::factory()->create();
        $this->actingAs($outsider)
            ->getJson("/api/v1/assistance/requests/{$requestId}")
            ->assertForbidden();
        $attachmentId = $request->attachments()->firstOrFail()->id;
        $this->actingAs($outsider)
            ->get("/api/v1/assistance/attachments/{$attachmentId}/download")
            ->assertForbidden();

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $expertUser = User::factory()->create();
        $expertResponse = $this->actingAs($admin)->postJson('/api/v1/assistance/admin/experts', [
            'user_id' => $expertUser->id,
            'specialization' => 'Research Methodology',
            'qualifications' => 'PhD',
        ]);
        $expertResponse->assertCreated()
            ->assertJsonPath('data.is_verified', true);
        $this->assertTrue($expertUser->fresh()->hasRole('academic_expert'));
        $expertId = $expertResponse->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/assistance/admin/requests/{$requestId}/assign", [
                'expert_id' => $expertId,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ServiceRequest::STATUS_ASSIGNED);

        $this->actingAs($student)
            ->getJson("/api/v1/assistance/requests/{$requestId}")
            ->assertOk()
            ->assertJsonPath('data.assigned_expert.id', $expertId);
        $this->actingAs($expertUser)
            ->getJson("/api/v1/assistance/requests/{$requestId}")
            ->assertOk();

        $this->actingAs($student)
            ->getJson('/api/v1/assistance/my-requests')
            ->assertOk()
            ->assertJsonPath('data.0.reference_code', $request->reference_code);

        $this->actingAs($expertUser)
            ->postJson("/api/v1/assistance/expert/requests/{$requestId}/quotations", [
                'amount' => 150000,
                'estimated_days' => 5,
                'notes' => 'Includes one review round.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $quotationId = $request->fresh()->latestQuotation->id;
        $this->actingAs($student)
            ->patchJson("/api/v1/assistance/quotations/{$quotationId}/respond", [
                'status' => 'accepted',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');
        $this->assertDatabaseHas('service_requests', [
            'id' => $requestId,
            'status' => ServiceRequest::STATUS_ACCEPTED,
            'agreed_price' => '150000.00',
        ]);

        $this->actingAs($expertUser)
            ->patchJson("/api/v1/assistance/expert/requests/{$requestId}/start")
            ->assertOk()
            ->assertJsonPath('data.status', ServiceRequest::STATUS_IN_PROGRESS);

        $deliverable = $this->actingAs($expertUser)->post(
            "/api/v1/assistance/expert/requests/{$requestId}/deliverables",
            [
                'file' => UploadedFile::fake()->createWithContent('draft.pdf', '%PDF-1.4 draft'),
                'notes' => 'First delivery.',
            ],
        );
        $deliverable->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonMissingPath('data.file_path');
        $deliverableId = $deliverable->json('data.id');
        Storage::disk('local')->assertExists(
            $request->fresh()->deliverables()->findOrFail($deliverableId)->file_path,
        );

        $this->actingAs($student)
            ->get("/api/v1/assistance/attachments/{$request->attachments()->firstOrFail()->id}/download")
            ->assertOk();
        $this->actingAs($student)
            ->get("/api/v1/assistance/deliverables/{$deliverableId}/download")
            ->assertOk();

        $this->actingAs($student)
            ->postJson("/api/v1/assistance/requests/{$requestId}/revisions", [
                'feedback' => 'Please clarify the sampling method.',
            ])
            ->assertCreated();
        $this->assertDatabaseHas('service_requests', [
            'id' => $requestId,
            'status' => ServiceRequest::STATUS_REVISION_REQUESTED,
        ]);

        $secondDelivery = $this->actingAs($expertUser)->post(
            "/api/v1/assistance/expert/requests/{$requestId}/deliverables",
            ['file' => UploadedFile::fake()->createWithContent('revised.pdf', '%PDF-1.4 revised')],
        );
        $secondDelivery->assertCreated()->assertJsonPath('data.version', 2);
        $this->assertDatabaseHas('service_revisions', [
            'service_request_id' => $requestId,
            'status' => 'resolved',
        ]);

        $this->actingAs($student)
            ->patchJson("/api/v1/assistance/requests/{$requestId}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', ServiceRequest::STATUS_COMPLETED);

        $this->actingAs($admin)
            ->getJson('/api/v1/assistance/admin/requests?status=completed')
            ->assertOk()
            ->assertJsonPath('data.0.id', $requestId);
    }
}
