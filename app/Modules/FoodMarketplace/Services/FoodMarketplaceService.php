<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Services;

use App\Models\User;
use App\Modules\FoodMarketplace\Models\FoodItem;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\Identity\Models\Role;
use App\Modules\Universities\Models\University;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class FoodMarketplaceService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function placeOrder(User $student, array $attributes): FoodOrder
    {
        return DB::transaction(function () use ($student, $attributes): FoodOrder {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($attributes['vendor_id']);
            abort_unless($vendor->is_verified && $vendor->is_open, 409, 'This vendor is not accepting orders.');
            abort_unless(
                $vendor->university()
                    ->where('is_active', true)
                    ->where('status', University::STATUS_APPROVED)
                    ->exists(),
                409,
                'This vendor is not available for an unapproved university.',
            );

            $fulfillmentType = $attributes['fulfillment_type'] ?? 'pickup';
            abort_unless(
                $fulfillmentType !== 'delivery' || $vendor->supports_delivery,
                422,
                'This vendor does not support delivery.',
            );

            $requestedItems = $attributes['items'];
            $foodItemIds = collect($requestedItems)->pluck('food_item_id')
                ->map(static fn (mixed $id): int => (int) $id);
            abort_unless($foodItemIds->count() === $foodItemIds->unique()->count(), 422);

            $foodItems = FoodItem::query()
                ->where('vendor_id', $vendor->id)
                ->where('is_available', true)
                ->whereIn('id', $foodItemIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            abort_unless($foodItems->count() === $foodItemIds->count(), 422, 'One or more items are unavailable.');

            $subtotalCents = 0;
            $lineItems = [];
            foreach ($requestedItems as $requestedItem) {
                $foodItem = $foodItems->get((int) $requestedItem['food_item_id']);
                $quantity = (int) $requestedItem['quantity'];
                $unitPriceCents = $this->toMinorUnits((string) $foodItem->price);
                $totalPriceCents = $unitPriceCents * $quantity;
                $subtotalCents += $totalPriceCents;
                $lineItems[] = [
                    'food_item' => $foodItem,
                    'quantity' => $quantity,
                    'unit_price' => $this->fromMinorUnits($unitPriceCents),
                    'total_price' => $this->fromMinorUnits($totalPriceCents),
                ];
            }

            $deliveryFeeCents = $fulfillmentType === 'delivery'
                ? $this->toMinorUnits((string) $vendor->delivery_fee)
                : 0;
            abort_if(
                $subtotalCents + $deliveryFeeCents > 9_999_999_999,
                422,
                'The order total exceeds the supported maximum.',
            );

            $year = now()->format('Y');
            $order = FoodOrder::query()->create([
                'order_number' => 'KMP-FD-'.$year.'-TMP-'.Str::uuid(),
                'student_id' => $student->id,
                'vendor_id' => $vendor->id,
                'university_id' => $vendor->university_id,
                'fulfillment_type' => $fulfillmentType,
                'delivery_address' => $fulfillmentType === 'delivery' ? $attributes['delivery_address'] : null,
                'customer_notes' => $attributes['customer_notes'] ?? null,
                'subtotal_amount' => $this->fromMinorUnits($subtotalCents),
                'delivery_fee' => $this->fromMinorUnits($deliveryFeeCents),
                'total_amount' => $this->fromMinorUnits($subtotalCents + $deliveryFeeCents),
                'payment_method' => $attributes['payment_method'] ?? 'cash',
                'payment_status' => 'unpaid',
                'status' => FoodOrder::STATUS_PENDING,
            ]);
            $order->order_number = 'KMP-FD-'.$year.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $order->save();

            foreach ($lineItems as $lineItem) {
                /** @var FoodItem $foodItem */
                $foodItem = $lineItem['food_item'];
                $order->items()->create([
                    'food_item_id' => $foodItem->id,
                    'item_name' => $foodItem->name,
                    'unit_price' => $lineItem['unit_price'],
                    'quantity' => $lineItem['quantity'],
                    'total_price' => $lineItem['total_price'],
                ]);
            }

            return $order->load(['vendor', 'items']);
        });
    }

    public function cancelOrder(FoodOrder $foodOrder, User $student): FoodOrder
    {
        return DB::transaction(function () use ($foodOrder, $student): FoodOrder {
            $lockedOrder = FoodOrder::query()->lockForUpdate()->findOrFail($foodOrder->id);
            abort_unless((int) $lockedOrder->student_id === $student->id, 403);
            abort_unless(
                $lockedOrder->status === FoodOrder::STATUS_PENDING,
                409,
                'Only pending orders can be cancelled.',
            );

            $lockedOrder->update(['status' => FoodOrder::STATUS_CANCELLED]);

            return $lockedOrder->fresh(['vendor', 'items']);
        });
    }

    public function transitionOrderStatus(
        FoodOrder $foodOrder,
        User $vendorUser,
        string $status,
        ?string $rejectionReason,
    ): FoodOrder {
        return DB::transaction(function () use ($foodOrder, $vendorUser, $status, $rejectionReason): FoodOrder {
            $lockedOrder = FoodOrder::query()->lockForUpdate()->findOrFail($foodOrder->id);
            $vendor = Vendor::query()->findOrFail($lockedOrder->vendor_id);
            abort_unless((int) $vendor->user_id === $vendorUser->id, 403);

            $allowedTransitions = [
                FoodOrder::STATUS_PENDING => [FoodOrder::STATUS_ACCEPTED, FoodOrder::STATUS_REJECTED],
                FoodOrder::STATUS_ACCEPTED => [FoodOrder::STATUS_PREPARING],
                FoodOrder::STATUS_PREPARING => [FoodOrder::STATUS_READY],
                FoodOrder::STATUS_READY => [FoodOrder::STATUS_COMPLETED],
            ];
            abort_unless(
                in_array($status, $allowedTransitions[$lockedOrder->status] ?? [], true),
                409,
                'This order status transition is not allowed.',
            );
            abort_unless(
                $status !== FoodOrder::STATUS_REJECTED || filled($rejectionReason),
                422,
                'A rejection reason is required.',
            );

            $lockedOrder->update([
                'status' => $status,
                'rejection_reason' => $status === FoodOrder::STATUS_REJECTED ? $rejectionReason : null,
            ]);

            return $lockedOrder->fresh(['student', 'vendor', 'items']);
        });
    }

    public function toggleVendorOpen(Vendor $vendor): Vendor
    {
        return DB::transaction(function () use ($vendor): Vendor {
            $lockedVendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            $lockedVendor->update(['is_open' => ! $lockedVendor->is_open]);

            return $lockedVendor->fresh(['university']);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createFoodItem(Vendor $vendor, array $attributes): FoodItem
    {
        $imagePath = $this->storeImage($attributes['image'] ?? null, $vendor);

        try {
            return DB::transaction(fn (): FoodItem => $vendor->foodItems()->create([
                'food_category_id' => $attributes['food_category_id'],
                'name' => $attributes['name'],
                'description' => $attributes['description'] ?? null,
                'price' => $attributes['price'],
                'preparation_minutes' => $attributes['preparation_minutes'] ?? 15,
                'image_path' => $imagePath,
                'is_available' => $attributes['is_available'] ?? true,
            ])->load('category'));
        } catch (Throwable $exception) {
            $this->deleteImage($imagePath);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateFoodItem(FoodItem $foodItem, array $attributes): FoodItem
    {
        $oldImagePath = $foodItem->image_path;
        $newImagePath = null;
        if (($attributes['image'] ?? null) instanceof UploadedFile) {
            $newImagePath = $this->storeImage(
                $attributes['image'],
                $foodItem->vendor()->firstOrFail(),
            );
        }

        try {
            $updatedItem = DB::transaction(function () use ($foodItem, $attributes, $newImagePath): FoodItem {
                $lockedItem = FoodItem::query()->lockForUpdate()->findOrFail($foodItem->id);
                $changes = $attributes;
                unset($changes['image']);
                if ($newImagePath !== null) {
                    $changes['image_path'] = $newImagePath;
                } elseif (array_key_exists('image', $attributes) && $attributes['image'] === null) {
                    $changes['image_path'] = null;
                }
                $lockedItem->update($changes);

                return $lockedItem->fresh('category');
            });
        } catch (Throwable $exception) {
            $this->deleteImage($newImagePath);

            throw $exception;
        }

        if ($newImagePath !== null || (array_key_exists('image', $attributes) && $attributes['image'] === null)) {
            $this->deleteImage($oldImagePath);
        }

        return $updatedItem;
    }

    public function deleteFoodItem(FoodItem $foodItem): void
    {
        abort_if(
            $foodItem->orderItems()->exists(),
            409,
            'A menu item referenced by an order cannot be deleted.',
        );

        $imagePath = $foodItem->image_path;
        DB::transaction(function () use ($foodItem): void {
            $lockedItem = FoodItem::query()->lockForUpdate()->findOrFail($foodItem->id);
            abort_if(
                $lockedItem->orderItems()->exists(),
                409,
                'A menu item referenced by an order cannot be deleted.',
            );
            $lockedItem->delete();
        });

        $this->deleteImage($imagePath);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function registerVendor(User $submittedBy, array $attributes): Vendor
    {
        return DB::transaction(function () use ($submittedBy, $attributes): Vendor {
            $vendorUser = User::query()->findOrFail($attributes['user_id']);
            $isAdminSubmission = $submittedBy->hasRole('admin');
            $vendor = $vendorUser->vendorProfile()->create([
                'university_id' => $attributes['university_id'],
                'submitted_by' => $submittedBy->id,
                'business_name' => $attributes['business_name'],
                'slug' => $attributes['slug'],
                'description' => $attributes['description'] ?? null,
                'location_on_campus' => $attributes['location_on_campus'],
                'contact_phone' => $attributes['contact_phone'],
                'opening_time' => $attributes['opening_time'] ?? null,
                'closing_time' => $attributes['closing_time'] ?? null,
                'is_open' => $isAdminSubmission,
                'is_verified' => $isAdminSubmission,
                'rejection_reason' => null,
                'supports_delivery' => $attributes['supports_delivery'] ?? false,
                'delivery_fee' => $attributes['delivery_fee'] ?? 0,
            ]);

            $role = Role::query()->where('name', 'vendor')->firstOrFail();
            $vendorUser->roles()->syncWithoutDetaching([$role->id]);

            return $vendor->load(['user', 'university']);
        });
    }

    public function verifyVendor(Vendor $vendor): Vendor
    {
        $vendor->update([
            'is_verified' => true,
            'rejection_reason' => null,
        ]);

        return $vendor->fresh(['user', 'university']);
    }

    public function rejectVendor(Vendor $vendor, string $rejectionReason): Vendor
    {
        $vendor->update([
            'is_verified' => false,
            'is_open' => false,
            'rejection_reason' => $rejectionReason,
        ]);

        return $vendor->fresh(['user', 'university']);
    }

    private function toMinorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function fromMinorUnits(int $amount): string
    {
        return sprintf('%d.%02d', intdiv($amount, 100), $amount % 100);
    }

    private function storeImage(mixed $image, Vendor $vendor): ?string
    {
        if ($image === null) {
            return null;
        }
        if (! $image instanceof UploadedFile) {
            throw new RuntimeException('The food item image must be a validated upload.');
        }

        $path = $image->store("food-items/{$vendor->id}", 'public');
        if ($path === false) {
            throw new RuntimeException('The food item image could not be stored.');
        }

        return $path;
    }

    private function deleteImage(?string $path): void
    {
        if ($path !== null && ! Storage::disk('public')->delete($path)) {
            report(new RuntimeException("Unable to remove food item image: {$path}"));
        }
    }
}
