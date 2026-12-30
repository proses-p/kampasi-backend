<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Policies;

use App\Models\User;
use App\Modules\FoodMarketplace\Models\FoodItem;
use App\Modules\FoodMarketplace\Models\Vendor;

class FoodItemPolicy
{
    public function create(User $user, Vendor $vendor): bool
    {
        return (int) $vendor->user_id === $user->id;
    }

    public function update(User $user, FoodItem $foodItem): bool
    {
        return (int) $foodItem->vendor?->user_id === $user->id;
    }

    public function toggleAvailability(User $user, FoodItem $foodItem): bool
    {
        return $this->update($user, $foodItem);
    }

    public function delete(User $user, FoodItem $foodItem): bool
    {
        return $this->update($user, $foodItem);
    }
}
