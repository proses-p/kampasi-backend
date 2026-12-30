<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Services;

use App\Models\User;
use App\Modules\CreativeStudio\Models\DesignAttachment;
use App\Modules\CreativeStudio\Models\DesignDeliverable;
use App\Modules\CreativeStudio\Models\Designer;
use App\Modules\CreativeStudio\Models\DesignQuotation;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\CreativeStudio\Models\DesignRevision;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CreativeStudioService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function submitRequest(User $student, array $attributes): DesignRequest
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($student, $attributes, &$storedPaths): DesignRequest {
                $year = now()->format('Y');
                $designRequest = DesignRequest::query()->create([
                    'reference_code' => 'KMP-CRT-'.$year.'-TMP-'.Str::uuid(),
                    'student_id' => $student->id,
                    'university_id' => $attributes['university_id'],
                    'service_id' => $attributes['service_id'],
                    'title' => $attributes['title'],
                    'design_brief' => $attributes['design_brief'],
                    'deadline' => $attributes['deadline'] ?? null,
                    'status' => DesignRequest::STATUS_SUBMITTED,
                ]);
                $designRequest->reference_code = 'KMP-CRT-'.$year.str_pad(
                    (string) $designRequest->id,
                    4,
                    '0',
                    STR_PAD_LEFT,
                );
                $designRequest->save();

                foreach ($attributes['attachments'] ?? [] as $file) {
                    if (! $file instanceof UploadedFile) {
                        throw new RuntimeException('Each design attachment must be a validated upload.');
                    }

                    $fileSize = $file->getSize();
                    if ($fileSize === false) {
                        throw new RuntimeException('The design attachment size could not be determined.');
                    }

                    $filePath = $file->store("studio/requests/{$designRequest->id}", 'local');
                    if ($filePath === false) {
                        throw new RuntimeException('A design attachment could not be stored.');
                    }
                    $storedPaths[] = $filePath;

                    $designRequest->attachments()->create([
                        'uploaded_by' => $student->id,
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $filePath,
                        'file_size' => $fileSize,
                    ]);
                }

                return $designRequest->load([
                    'service',
                    'university',
                    'attachments',
                ]);
            });
        } catch (Throwable $exception) {
            $this->removeStoredFiles($storedPaths);

            throw $exception;
        }
    }

    /**
     * @param  array{amount: numeric-string|int|float, estimated_days: int|string, notes?: string|null}  $attributes
     */
    public function createQuotation(DesignRequest $designRequest, User $user, array $attributes): DesignQuotation
    {
        $designer = $user->designerProfile()->firstOrFail();

        return DB::transaction(function () use ($designRequest, $designer, $attributes): DesignQuotation {
            $lockedRequest = DesignRequest::query()->lockForUpdate()->findOrFail($designRequest->id);
            abort_unless((int) $lockedRequest->assigned_designer_id === $designer->id, 403);
            abort_unless(in_array($lockedRequest->status, [
                DesignRequest::STATUS_ASSIGNED,
                DesignRequest::STATUS_QUOTED,
            ], true), 409, 'This design request is not accepting a quotation.');
            abort_if(
                $lockedRequest->quotations()->where('status', DesignQuotation::STATUS_PENDING)->exists(),
                409,
                'A pending quotation already exists for this design request.',
            );

            $quotation = $lockedRequest->quotations()->create([
                'designer_id' => $designer->id,
                'amount' => $attributes['amount'],
                'estimated_days' => $attributes['estimated_days'],
                'notes' => $attributes['notes'] ?? null,
                'status' => DesignQuotation::STATUS_PENDING,
            ]);
            $lockedRequest->update(['status' => DesignRequest::STATUS_QUOTED]);

            return $quotation->load('designer.user');
        });
    }

    public function respondToQuotation(DesignQuotation $quotation, User $student, string $status): DesignQuotation
    {
        return DB::transaction(function () use ($quotation, $student, $status): DesignQuotation {
            $lockedQuotation = DesignQuotation::query()->lockForUpdate()->findOrFail($quotation->id);
            $designRequest = DesignRequest::query()->lockForUpdate()
                ->findOrFail($lockedQuotation->design_request_id);
            abort_unless((int) $designRequest->student_id === $student->id, 403);
            abort_unless(
                $lockedQuotation->status === DesignQuotation::STATUS_PENDING
                    && $designRequest->status === DesignRequest::STATUS_QUOTED,
                409,
                'This design quotation can no longer be answered.',
            );

            $lockedQuotation->update([
                'status' => $status,
                'responded_at' => now(),
            ]);

            if ($status === DesignQuotation::STATUS_ACCEPTED) {
                $designRequest->update([
                    'status' => DesignRequest::STATUS_ACCEPTED,
                    'agreed_price' => $lockedQuotation->amount,
                ]);
            }

            return $lockedQuotation->fresh(['designer', 'designRequest']);
        });
    }

    public function requestRevision(DesignRequest $designRequest, User $student, string $feedback): DesignRevision
    {
        return DB::transaction(function () use ($designRequest, $student, $feedback): DesignRevision {
            $lockedRequest = DesignRequest::query()->lockForUpdate()->findOrFail($designRequest->id);
            abort_unless((int) $lockedRequest->student_id === $student->id, 403);
            $maxRevisions = (int) $lockedRequest->service()->value('max_revisions');
            abort_unless(
                $lockedRequest->status === DesignRequest::STATUS_DELIVERED
                    && $lockedRequest->revisions_used < $maxRevisions,
                409,
                'This design request cannot accept another revision.',
            );

            $revision = $lockedRequest->revisions()->create([
                'requested_by' => $student->id,
                'feedback' => $feedback,
                'status' => DesignRevision::STATUS_OPEN,
            ]);
            $lockedRequest->update([
                'status' => DesignRequest::STATUS_REVISION_REQUESTED,
                'revisions_used' => $lockedRequest->revisions_used + 1,
            ]);

            return $revision;
        });
    }

    public function completeRequest(DesignRequest $designRequest, User $student): DesignRequest
    {
        return DB::transaction(function () use ($designRequest, $student): DesignRequest {
            $lockedRequest = DesignRequest::query()->lockForUpdate()->findOrFail($designRequest->id);
            abort_unless((int) $lockedRequest->student_id === $student->id, 403);
            abort_unless(
                $lockedRequest->status === DesignRequest::STATUS_DELIVERED,
                409,
                'Only a delivered design request can be completed.',
            );

            $lockedRequest->update(['status' => DesignRequest::STATUS_COMPLETED]);

            return $lockedRequest->fresh();
        });
    }

    public function startRequest(DesignRequest $designRequest, User $user): DesignRequest
    {
        $designer = $user->designerProfile()->firstOrFail();

        return DB::transaction(function () use ($designRequest, $designer): DesignRequest {
            $lockedRequest = DesignRequest::query()->lockForUpdate()->findOrFail($designRequest->id);
            abort_unless((int) $lockedRequest->assigned_designer_id === $designer->id, 403);
            if ($lockedRequest->status === DesignRequest::STATUS_IN_PROGRESS) {
                return $lockedRequest->fresh();
            }
            abort_unless(
                $lockedRequest->status === DesignRequest::STATUS_ACCEPTED,
                409,
                'Only an accepted design request can be started.',
            );

            $lockedRequest->update(['status' => DesignRequest::STATUS_IN_PROGRESS]);

            return $lockedRequest->fresh();
        });
    }

    public function uploadDeliverable(
        DesignRequest $designRequest,
        User $user,
        UploadedFile $file,
        ?string $notes,
    ): DesignDeliverable {
        $fileSize = $file->getSize();
        if ($fileSize === false) {
            throw new RuntimeException('The design deliverable size could not be determined.');
        }

        $storedPaths = [];

        try {
            return DB::transaction(function () use (
                $designRequest,
                $user,
                $file,
                $fileSize,
                $notes,
                &$storedPaths,
            ): DesignDeliverable {
                $lockedRequest = DesignRequest::query()->lockForUpdate()->findOrFail($designRequest->id);
                $designer = $user->designerProfile()->firstOrFail();
                abort_unless((int) $lockedRequest->assigned_designer_id === $designer->id, 403);
                abort_unless(in_array($lockedRequest->status, [
                    DesignRequest::STATUS_IN_PROGRESS,
                    DesignRequest::STATUS_REVISION_REQUESTED,
                ], true), 409, 'This design request is not ready for a deliverable.');

                $version = ((int) $lockedRequest->deliverables()->max('version')) + 1;
                $filePath = $file->store("studio/deliverables/{$lockedRequest->id}", 'local');
                if ($filePath === false) {
                    throw new RuntimeException('The design deliverable could not be stored.');
                }
                $storedPaths[] = $filePath;

                $deliverable = $lockedRequest->deliverables()->create([
                    'designer_id' => $designer->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $filePath,
                    'file_size' => $fileSize,
                    'notes' => $notes,
                    'version' => $version,
                ]);

                $lockedRequest->revisions()
                    ->where('status', DesignRevision::STATUS_OPEN)
                    ->update(['status' => DesignRevision::STATUS_RESOLVED]);
                $lockedRequest->update(['status' => DesignRequest::STATUS_DELIVERED]);

                return $deliverable;
            });
        } catch (Throwable $exception) {
            $this->removeStoredFiles($storedPaths);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function registerDesigner(array $attributes): Designer
    {
        return DB::transaction(function () use ($attributes): Designer {
            $designerUser = User::query()->findOrFail($attributes['user_id']);
            $designer = $designerUser->designerProfile()->create([
                'specialty' => $attributes['specialty'],
                'portfolio_url' => $attributes['portfolio_url'] ?? null,
                'bio' => $attributes['bio'] ?? null,
                'is_verified' => true,
                'is_available' => true,
            ]);

            $role = Role::query()->where('name', 'designer')->firstOrFail();
            $designerUser->roles()->syncWithoutDetaching([$role->id]);

            return $designer->load('user');
        });
    }

    public function assignDesigner(DesignRequest $designRequest, int $designerId): DesignRequest
    {
        return DB::transaction(function () use ($designRequest, $designerId): DesignRequest {
            $lockedRequest = DesignRequest::query()->lockForUpdate()->findOrFail($designRequest->id);
            $designer = Designer::query()
                ->where('is_verified', true)
                ->where('is_available', true)
                ->findOrFail($designerId);
            abort_unless(in_array($lockedRequest->status, [
                DesignRequest::STATUS_SUBMITTED,
                DesignRequest::STATUS_ASSIGNED,
            ], true), 409, 'This design request can no longer be assigned.');
            $lockedRequest->update([
                'assigned_designer_id' => $designer->id,
                'status' => DesignRequest::STATUS_ASSIGNED,
            ]);

            return $lockedRequest->fresh(['assignedDesigner.user', 'service']);
        });
    }

    public function downloadAttachment(DesignAttachment $attachment): StreamedResponse
    {
        return $this->downloadPrivateFile($attachment->file_path, $attachment->file_name);
    }

    public function downloadDeliverable(DesignDeliverable $deliverable): StreamedResponse
    {
        return $this->downloadPrivateFile($deliverable->file_path, $deliverable->file_name);
    }

    /**
     * @param  list<string>  $paths
     */
    private function removeStoredFiles(array $paths): void
    {
        foreach ($paths as $path) {
            if (! Storage::disk('local')->delete($path)) {
                report(new RuntimeException("Unable to remove unreferenced creative studio file: {$path}"));
            }
        }
    }

    private function downloadPrivateFile(string $path, string $fileName): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404, 'The requested file is unavailable.');

        return $disk->download($path, $fileName);
    }
}
