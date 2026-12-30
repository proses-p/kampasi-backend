<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Services;

use App\Models\User;
use App\Modules\AcademicAssistance\Models\Expert;
use App\Modules\AcademicAssistance\Models\Quotation;
use App\Modules\AcademicAssistance\Models\RequestAttachment;
use App\Modules\AcademicAssistance\Models\ServiceDeliverable;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\AcademicAssistance\Models\ServiceRevision;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AcademicAssistanceService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function submitRequest(User $student, array $attributes): ServiceRequest
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($student, $attributes, &$storedPaths): ServiceRequest {
                $year = now()->format('Y');
                $serviceRequest = ServiceRequest::query()->create([
                    'reference_code' => 'KMP-ACA-'.$year.'-TMP-'.Str::uuid(),
                    'student_id' => $student->id,
                    'university_id' => $attributes['university_id'],
                    'service_id' => $attributes['service_id'],
                    'title' => $attributes['title'],
                    'instructions' => $attributes['instructions'],
                    'deadline' => $attributes['deadline'] ?? null,
                    'status' => ServiceRequest::STATUS_SUBMITTED,
                ]);
                $serviceRequest->reference_code = 'KMP-ACA-'.$year.str_pad(
                    (string) $serviceRequest->id,
                    4,
                    '0',
                    STR_PAD_LEFT,
                );
                $serviceRequest->save();

                foreach ($attributes['attachments'] ?? [] as $file) {
                    if (! $file instanceof UploadedFile) {
                        throw new RuntimeException('Each request attachment must be a validated upload.');
                    }

                    $fileSize = $file->getSize();
                    if ($fileSize === false) {
                        throw new RuntimeException('The request attachment size could not be determined.');
                    }

                    $filePath = $file->store("assistance/requests/{$serviceRequest->id}", 'local');
                    if ($filePath === false) {
                        throw new RuntimeException('A request attachment could not be stored.');
                    }
                    $storedPaths[] = $filePath;

                    $serviceRequest->attachments()->create([
                        'uploaded_by' => $student->id,
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $filePath,
                        'file_size' => $fileSize,
                    ]);
                }

                return $serviceRequest->load([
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
    public function createQuotation(ServiceRequest $serviceRequest, User $user, array $attributes): Quotation
    {
        $expert = $user->expertProfile()->firstOrFail();

        return DB::transaction(function () use ($serviceRequest, $expert, $attributes): Quotation {
            $lockedRequest = ServiceRequest::query()->lockForUpdate()->findOrFail($serviceRequest->id);
            abort_unless((int) $lockedRequest->assigned_expert_id === $expert->id, 403);
            abort_unless(in_array($lockedRequest->status, [
                ServiceRequest::STATUS_ASSIGNED,
                ServiceRequest::STATUS_QUOTED,
            ], true), 409, 'This request is not accepting a quotation.');
            abort_if(
                $lockedRequest->quotations()->where('status', Quotation::STATUS_PENDING)->exists(),
                409,
                'A pending quotation already exists for this request.',
            );

            $quotation = $lockedRequest->quotations()->create([
                'expert_id' => $expert->id,
                'amount' => $attributes['amount'],
                'estimated_days' => $attributes['estimated_days'],
                'notes' => $attributes['notes'] ?? null,
                'status' => Quotation::STATUS_PENDING,
            ]);
            $lockedRequest->update(['status' => ServiceRequest::STATUS_QUOTED]);

            return $quotation->load('expert.user');
        });
    }

    public function respondToQuotation(Quotation $quotation, User $student, string $status): Quotation
    {
        return DB::transaction(function () use ($quotation, $student, $status): Quotation {
            $lockedQuotation = Quotation::query()->lockForUpdate()->findOrFail($quotation->id);
            $serviceRequest = ServiceRequest::query()->lockForUpdate()
                ->findOrFail($lockedQuotation->service_request_id);
            abort_unless((int) $serviceRequest->student_id === $student->id, 403);
            abort_unless(
                $lockedQuotation->status === Quotation::STATUS_PENDING
                    && $serviceRequest->status === ServiceRequest::STATUS_QUOTED,
                409,
                'This quotation can no longer be answered.',
            );

            $lockedQuotation->update([
                'status' => $status,
                'responded_at' => now(),
            ]);

            if ($status === Quotation::STATUS_ACCEPTED) {
                $serviceRequest->update([
                    'status' => ServiceRequest::STATUS_ACCEPTED,
                    'agreed_price' => $lockedQuotation->amount,
                ]);
            }

            return $lockedQuotation->fresh(['expert', 'serviceRequest']);
        });
    }

    public function requestRevision(ServiceRequest $serviceRequest, User $student, string $feedback): ServiceRevision
    {
        return DB::transaction(function () use ($serviceRequest, $student, $feedback): ServiceRevision {
            $lockedRequest = ServiceRequest::query()->lockForUpdate()->findOrFail($serviceRequest->id);
            abort_unless((int) $lockedRequest->student_id === $student->id, 403);
            abort_unless(
                $lockedRequest->status === ServiceRequest::STATUS_DELIVERED,
                409,
                'A revision can only be requested after delivery.',
            );

            $revision = $lockedRequest->revisions()->create([
                'requested_by' => $student->id,
                'feedback' => $feedback,
                'status' => ServiceRevision::STATUS_OPEN,
            ]);
            $lockedRequest->update(['status' => ServiceRequest::STATUS_REVISION_REQUESTED]);

            return $revision;
        });
    }

    public function completeRequest(ServiceRequest $serviceRequest, User $student): ServiceRequest
    {
        return DB::transaction(function () use ($serviceRequest, $student): ServiceRequest {
            $lockedRequest = ServiceRequest::query()->lockForUpdate()->findOrFail($serviceRequest->id);
            abort_unless((int) $lockedRequest->student_id === $student->id, 403);
            abort_unless(
                $lockedRequest->status === ServiceRequest::STATUS_DELIVERED,
                409,
                'Only a delivered request can be completed.',
            );

            $lockedRequest->update(['status' => ServiceRequest::STATUS_COMPLETED]);

            return $lockedRequest->fresh();
        });
    }

    public function startRequest(ServiceRequest $serviceRequest, User $user): ServiceRequest
    {
        $expert = $user->expertProfile()->firstOrFail();

        return DB::transaction(function () use ($serviceRequest, $expert): ServiceRequest {
            $lockedRequest = ServiceRequest::query()->lockForUpdate()->findOrFail($serviceRequest->id);
            abort_unless((int) $lockedRequest->assigned_expert_id === $expert->id, 403);
            if ($lockedRequest->status === ServiceRequest::STATUS_IN_PROGRESS) {
                return $lockedRequest->fresh();
            }
            abort_unless(
                $lockedRequest->status === ServiceRequest::STATUS_ACCEPTED,
                409,
                'Only an accepted request can be started.',
            );

            $lockedRequest->update(['status' => ServiceRequest::STATUS_IN_PROGRESS]);

            return $lockedRequest->fresh();
        });
    }

    public function uploadDeliverable(
        ServiceRequest $serviceRequest,
        User $user,
        UploadedFile $file,
        ?string $notes,
    ): ServiceDeliverable {
        $fileSize = $file->getSize();
        if ($fileSize === false) {
            throw new RuntimeException('The deliverable file size could not be determined.');
        }

        $storedPaths = [];

        try {
            return DB::transaction(function () use (
                $serviceRequest,
                $user,
                $file,
                $fileSize,
                $notes,
                &$storedPaths,
            ): ServiceDeliverable {
                $lockedRequest = ServiceRequest::query()->lockForUpdate()->findOrFail($serviceRequest->id);
                $expert = $user->expertProfile()->firstOrFail();
                abort_unless((int) $lockedRequest->assigned_expert_id === $expert->id, 403);
                abort_unless(in_array($lockedRequest->status, [
                    ServiceRequest::STATUS_IN_PROGRESS,
                    ServiceRequest::STATUS_REVISION_REQUESTED,
                ], true), 409, 'This request is not ready for a deliverable.');

                $version = ((int) $lockedRequest->deliverables()->max('version')) + 1;
                $filePath = $file->store("assistance/deliverables/{$lockedRequest->id}", 'local');
                if ($filePath === false) {
                    throw new RuntimeException('The deliverable file could not be stored.');
                }
                $storedPaths[] = $filePath;

                $deliverable = $lockedRequest->deliverables()->create([
                    'expert_id' => $expert->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $filePath,
                    'file_size' => $fileSize,
                    'notes' => $notes,
                    'version' => $version,
                ]);

                $lockedRequest->revisions()
                    ->where('status', ServiceRevision::STATUS_OPEN)
                    ->update(['status' => ServiceRevision::STATUS_RESOLVED]);
                $lockedRequest->update(['status' => ServiceRequest::STATUS_DELIVERED]);

                return $deliverable;
            });
        } catch (Throwable $exception) {
            $this->removeStoredFiles($storedPaths);

            throw $exception;
        }
    }

    public function registerExpert(array $attributes): Expert
    {
        return DB::transaction(function () use ($attributes): Expert {
            $expertUser = User::query()->findOrFail($attributes['user_id']);
            $expert = $expertUser->expertProfile()->create([
                'specialization' => $attributes['specialization'],
                'bio' => $attributes['bio'] ?? null,
                'qualifications' => $attributes['qualifications'] ?? null,
                'is_verified' => true,
                'is_available' => true,
            ]);

            $role = Role::query()->where('name', 'academic_expert')->firstOrFail();
            $expertUser->roles()->syncWithoutDetaching([$role->id]);

            return $expert->load('user');
        });
    }

    public function assignExpert(ServiceRequest $serviceRequest, int $expertId): ServiceRequest
    {
        return DB::transaction(function () use ($serviceRequest, $expertId): ServiceRequest {
            $lockedRequest = ServiceRequest::query()->lockForUpdate()->findOrFail($serviceRequest->id);
            $expert = Expert::query()->where('is_verified', true)->where('is_available', true)->findOrFail($expertId);
            abort_unless(in_array($lockedRequest->status, [
                ServiceRequest::STATUS_SUBMITTED,
                ServiceRequest::STATUS_ASSIGNED,
            ], true), 409, 'This request can no longer be assigned.');
            $lockedRequest->update([
                'assigned_expert_id' => $expert->id,
                'status' => ServiceRequest::STATUS_ASSIGNED,
            ]);

            return $lockedRequest->fresh(['assignedExpert.user', 'service']);
        });
    }

    public function downloadAttachment(RequestAttachment $attachment): StreamedResponse
    {
        return $this->downloadPrivateFile($attachment->file_path, $attachment->file_name);
    }

    public function downloadDeliverable(ServiceDeliverable $deliverable): StreamedResponse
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
                report(new RuntimeException("Unable to remove unreferenced assistance file: {$path}"));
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
