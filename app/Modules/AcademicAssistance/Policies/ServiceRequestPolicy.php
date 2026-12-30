<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Policies;

use App\Models\User;
use App\Modules\AcademicAssistance\Models\Quotation;
use App\Modules\AcademicAssistance\Models\RequestAttachment;
use App\Modules\AcademicAssistance\Models\ServiceDeliverable;
use App\Modules\AcademicAssistance\Models\ServiceRequest;

class ServiceRequestPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole('student');
    }

    public function view(User $user, ServiceRequest $serviceRequest): bool
    {
        return $this->isAdmin($user)
            || (int) $serviceRequest->student_id === $user->id
            || (int) $serviceRequest->assignedExpert?->user_id === $user->id;
    }

    public function downloadAttachment(User $user, RequestAttachment $attachment): bool
    {
        return $this->view($user, $attachment->serviceRequest);
    }

    public function downloadDeliverable(User $user, ServiceDeliverable $deliverable): bool
    {
        return $this->view($user, $deliverable->serviceRequest);
    }

    public function respondToQuotation(User $user, Quotation $quotation): bool
    {
        return $this->isOwner($user, $quotation->serviceRequest)
            && $quotation->status === Quotation::STATUS_PENDING
            && $quotation->serviceRequest->status === ServiceRequest::STATUS_QUOTED;
    }

    public function requestRevision(User $user, ServiceRequest $serviceRequest): bool
    {
        return $this->isOwner($user, $serviceRequest)
            && $serviceRequest->status === ServiceRequest::STATUS_DELIVERED;
    }

    public function complete(User $user, ServiceRequest $serviceRequest): bool
    {
        return $this->isOwner($user, $serviceRequest)
            && $serviceRequest->status === ServiceRequest::STATUS_DELIVERED;
    }

    public function quote(User $user, ServiceRequest $serviceRequest): bool
    {
        return (int) $serviceRequest->assignedExpert?->user_id === $user->id
            && in_array($serviceRequest->status, [
                ServiceRequest::STATUS_ASSIGNED,
                ServiceRequest::STATUS_QUOTED,
            ], true);
    }

    public function start(User $user, ServiceRequest $serviceRequest): bool
    {
        return (int) $serviceRequest->assignedExpert?->user_id === $user->id
            && in_array($serviceRequest->status, [
                ServiceRequest::STATUS_ACCEPTED,
                ServiceRequest::STATUS_IN_PROGRESS,
            ], true);
    }

    public function uploadDeliverable(User $user, ServiceRequest $serviceRequest): bool
    {
        return (int) $serviceRequest->assignedExpert?->user_id === $user->id
            && in_array($serviceRequest->status, [
                ServiceRequest::STATUS_IN_PROGRESS,
                ServiceRequest::STATUS_REVISION_REQUESTED,
            ], true);
    }

    public function assignExpert(User $user, ServiceRequest $serviceRequest): bool
    {
        return $this->isAdmin($user);
    }

    private function isOwner(User $user, ServiceRequest $serviceRequest): bool
    {
        return (int) $serviceRequest->student_id === $user->id;
    }

    private function isAdmin(User $user): bool
    {
        return $user->hasRole('admin');
    }
}
