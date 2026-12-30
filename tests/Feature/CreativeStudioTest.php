<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\CreativeStudio\Database\Seeders\DesignServiceSeeder;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\CreativeStudio\Models\DesignService;
use App\Modules\Identity\Database\Seeders\RolesSeeder;
use App\Modules\Identity\Models\Role;
use App\Modules\Universities\Database\Seeders\MzumbeSeeder;
use App\Modules\Universities\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CreativeStudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_registers_creative_services(): void
    {
        $this->seed();

        $this->assertDatabaseCount('design_services', 7);
        $this->assertDatabaseHas('design_services', [
            'slug' => 'logo-design',
            'is_active' => true,
        ]);
    }

    public function test_design_request_quotation_delivery_and_revision_limit_lifecycle(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class, DesignServiceSeeder::class]);
        Storage::fake('local');

        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $service = DesignService::query()->where('slug', 'logo-design')->firstOrFail();
        $this->assertSame(2, $service->max_revisions);

        $this->getJson('/api/v1/studio/services')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'logo-design']);

        $submission = $this->actingAs($student)->post('/api/v1/studio/requests', [
            'university_id' => $university->id,
            'service_id' => $service->id,
            'title' => 'Student association logo',
            'design_brief' => 'Create a blue and gold logo in square dimensions.',
            'attachments' => [
                UploadedFile::fake()->createWithContent('brand-reference.pdf', '%PDF-1.4 design reference'),
            ],
        ]);
        $submission->assertCreated()
            ->assertJsonPath('data.status', DesignRequest::STATUS_SUBMITTED)
            ->assertJsonPath('data.attachments.0.file_name', 'brand-reference.pdf')
            ->assertJsonMissingPath('data.attachments.0.file_path');

        $requestId = $submission->json('data.id');
        $designRequest = DesignRequest::query()->findOrFail($requestId);
        $this->assertMatchesRegularExpression('/^KMP-CRT-\d{8,}$/', $designRequest->reference_code);
        Storage::disk('local')->assertExists($designRequest->attachments()->firstOrFail()->file_path);

        $outsider = User::factory()->create();
        $this->actingAs($outsider)
            ->getJson("/api/v1/studio/requests/{$requestId}")
            ->assertForbidden();
        $attachmentId = $designRequest->attachments()->firstOrFail()->id;
        $this->actingAs($outsider)
            ->get("/api/v1/studio/attachments/{$attachmentId}/download")
            ->assertForbidden();

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $designerUser = User::factory()->create();
        $designerResponse = $this->actingAs($admin)->postJson('/api/v1/studio/admin/designers', [
            'user_id' => $designerUser->id,
            'specialty' => 'Brand Identity',
            'portfolio_url' => 'https://portfolio.example.test',
        ]);
        $designerResponse->assertCreated()
            ->assertJsonPath('data.is_verified', true);
        $this->assertTrue($designerUser->fresh()->hasRole('designer'));
        $designerId = $designerResponse->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/studio/admin/requests/{$requestId}/assign", [
                'designer_id' => $designerId,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', DesignRequest::STATUS_ASSIGNED);

        $this->actingAs($student)
            ->getJson("/api/v1/studio/requests/{$requestId}")
            ->assertOk()
            ->assertJsonPath('data.assigned_designer.id', $designerId);
        $this->actingAs($designerUser)
            ->getJson("/api/v1/studio/requests/{$requestId}")
            ->assertOk();

        $this->actingAs($designerUser)
            ->postJson("/api/v1/studio/designer/requests/{$requestId}/quotations", [
                'amount' => 75000,
                'estimated_days' => 4,
                'notes' => 'Includes two refinements.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $quotationId = $designRequest->fresh()->latestQuotation->id;
        $this->actingAs($student)
            ->patchJson("/api/v1/studio/quotations/{$quotationId}/respond", [
                'status' => 'accepted',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');
        $this->assertDatabaseHas('design_requests', [
            'id' => $requestId,
            'status' => DesignRequest::STATUS_ACCEPTED,
            'agreed_price' => '75000.00',
        ]);

        $this->actingAs($designerUser)
            ->patchJson("/api/v1/studio/designer/requests/{$requestId}/start")
            ->assertOk()
            ->assertJsonPath('data.status', DesignRequest::STATUS_IN_PROGRESS);

        $deliverable = $this->actingAs($designerUser)->post(
            "/api/v1/studio/designer/requests/{$requestId}/deliverables",
            [
                'file' => UploadedFile::fake()->createWithContent('logo-draft.pdf', '%PDF-1.4 first logo'),
                'notes' => 'Initial design.',
            ],
        );
        $deliverable->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonMissingPath('data.file_path');
        $deliverableId = $deliverable->json('data.id');
        Storage::disk('local')->assertExists(
            $designRequest->fresh()->deliverables()->findOrFail($deliverableId)->file_path,
        );

        $this->actingAs($student)
            ->get("/api/v1/studio/attachments/{$attachmentId}/download")
            ->assertOk();
        $this->actingAs($student)
            ->get("/api/v1/studio/deliverables/{$deliverableId}/download")
            ->assertOk();

        $this->actingAs($student)
            ->postJson("/api/v1/studio/requests/{$requestId}/revisions", [
                'feedback' => 'Please make the lettering larger.',
            ])
            ->assertCreated();

        $secondDelivery = $this->actingAs($designerUser)->post(
            "/api/v1/studio/designer/requests/{$requestId}/deliverables",
            ['file' => UploadedFile::fake()->createWithContent('logo-revised.pdf', '%PDF-1.4 second logo')],
        );
        $secondDelivery->assertCreated()->assertJsonPath('data.version', 2);

        $this->actingAs($student)
            ->postJson("/api/v1/studio/requests/{$requestId}/revisions", [
                'feedback' => 'Please adjust the spacing.',
            ])
            ->assertCreated();
        $thirdDelivery = $this->actingAs($designerUser)->post(
            "/api/v1/studio/designer/requests/{$requestId}/deliverables",
            ['file' => UploadedFile::fake()->createWithContent('logo-final.pdf', '%PDF-1.4 final logo')],
        );
        $thirdDelivery->assertCreated()->assertJsonPath('data.version', 3);

        $this->actingAs($student)
            ->postJson("/api/v1/studio/requests/{$requestId}/revisions", [
                'feedback' => 'A third revision is beyond the service limit.',
            ])
            ->assertForbidden();
        $this->assertDatabaseHas('design_requests', [
            'id' => $requestId,
            'revisions_used' => 2,
            'status' => DesignRequest::STATUS_DELIVERED,
        ]);

        $this->actingAs($student)
            ->patchJson("/api/v1/studio/requests/{$requestId}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', DesignRequest::STATUS_COMPLETED);

        $this->actingAs($admin)
            ->getJson('/api/v1/studio/admin/requests?status=completed')
            ->assertOk()
            ->assertJsonPath('data.0.id', $requestId);
    }
}
