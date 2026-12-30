<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Policies;

use App\Models\User;
use App\Modules\FoodMarketplace\Models\FoodOrder;

class FoodOrderPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole('student');
    }

    public function view(User $user, FoodOrder $foodOrder): bool
    {
        return $user->hasRole('admin')
            || (int) $foodOrder->student_id === $user->id
            || (int) $foodOrder->vendor?->user_id === $user->id;
    }

    public function cancel(User $user, FoodOrder $foodOrder): bool
    {
        return (int) $foodOrder->student_id === $user->id
            && $foodOrder->status === FoodOrder::STATUS_PENDING;
    }

    public function manageStatus(User $user, FoodOrder $foodOrder): bool
    {
        return (int) $foodOrder->vendor?->user_id === $user->id;
    }

    public function transitionStatus(User $user, FoodOrder $foodOrder, mixed $status): bool
    {
        if (! $this->manageStatus($user, $foodOrder) || ! is_string($status)) {
            return false;
        }

        $allowedTransitions = [
            FoodOrder::STATUS_PENDING => [FoodOrder::STATUS_ACCEPTED, FoodOrder::STATUS_REJECTED],
            FoodOrder::STATUS_ACCEPTED => [FoodOrder::STATUS_PREPARING],
            FoodOrder::STATUS_PREPARING => [FoodOrder::STATUS_READY],
            FoodOrder::STATUS_READY => [FoodOrder::STATUS_COMPLETED],
        ];

        return in_array($status, $allowedTransitions[$foodOrder->status] ?? [], true);
    }
}
