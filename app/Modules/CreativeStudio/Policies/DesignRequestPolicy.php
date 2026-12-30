<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Policies;

use App\Models\User;
use App\Modules\CreativeStudio\Models\DesignAttachment;
use App\Modules\CreativeStudio\Models\DesignDeliverable;
use App\Modules\CreativeStudio\Models\DesignQuotation;
use App\Modules\CreativeStudio\Models\DesignRequest;

class DesignRequestPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole('student');
    }

    public function view(User $user, DesignRequest $designRequest): bool
    {
        return $this->isAdmin($user)
            || (int) $designRequest->student_id === $user->id
            || (int) $designRequest->assignedDesigner?->user_id === $user->id;
    }

    public function downloadAttachment(User $user, DesignAttachment $attachment): bool
    {
        return $this->view($user, $attachment->designRequest);
    }

    public function downloadDeliverable(User $user, DesignDeliverable $deliverable): bool
    {
        return $this->view($user, $deliverable->designRequest);
    }

    public function respondToQuotation(User $user, DesignQuotation $quotation): bool
    {
        return $this->isOwner($user, $quotation->designRequest)
            && $quotation->status === DesignQuotation::STATUS_PENDING
            && $quotation->designRequest->status === DesignRequest::STATUS_QUOTED;
    }

    public function requestRevision(User $user, DesignRequest $designRequest): bool
    {
        return $this->isOwner($user, $designRequest)
            && $designRequest->status === DesignRequest::STATUS_DELIVERED
            && $designRequest->revisions_used < $designRequest->service->max_revisions;
    }

    public function complete(User $user, DesignRequest $designRequest): bool
    {
        return $this->isOwner($user, $designRequest)
            && $designRequest->status === DesignRequest::STATUS_DELIVERED;
    }

    public function quote(User $user, DesignRequest $designRequest): bool
    {
        return (int) $designRequest->assignedDesigner?->user_id === $user->id
            && in_array($designRequest->status, [
                DesignRequest::STATUS_ASSIGNED,
                DesignRequest::STATUS_QUOTED,
            ], true);
    }

    public function start(User $user, DesignRequest $designRequest): bool
    {
        return (int) $designRequest->assignedDesigner?->user_id === $user->id
            && in_array($designRequest->status, [
                DesignRequest::STATUS_ACCEPTED,
                DesignRequest::STATUS_IN_PROGRESS,
            ], true);
    }

    public function uploadDeliverable(User $user, DesignRequest $designRequest): bool
    {
        return (int) $designRequest->assignedDesigner?->user_id === $user->id
            && in_array($designRequest->status, [
                DesignRequest::STATUS_IN_PROGRESS,
                DesignRequest::STATUS_REVISION_REQUESTED,
            ], true);
    }

    public function assignDesigner(User $user, DesignRequest $designRequest): bool
    {
        return $this->isAdmin($user);
    }

    private function isOwner(User $user, DesignRequest $designRequest): bool
    {
        return (int) $designRequest->student_id === $user->id;
    }

    private function isAdmin(User $user): bool
    {
        return $user->hasRole('admin');
    }
}
