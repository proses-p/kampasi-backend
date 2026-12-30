<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Requests;

use App\Modules\FoodMarketplace\Models\FoodItem;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Models\Vendor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PlaceFoodOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', FoodOrder::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'vendor_id' => [
                'required',
                'integer',
                Rule::exists('vendors', 'id')
                    ->where('is_verified', true)
                    ->where('is_open', true),
            ],
            'fulfillment_type' => ['sometimes', 'in:pickup,delivery'],
            'delivery_address' => ['required_if:fulfillment_type,delivery', 'nullable', 'string', 'max:1000'],
            'payment_method' => ['sometimes', 'in:mobile_money,cash'],
            'customer_notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.food_item_id' => ['required', 'integer', 'distinct', 'exists:food_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:65535'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $vendor = Vendor::query()->find($this->integer('vendor_id'));
                if ($vendor === null || ! $vendor->is_verified || ! $vendor->is_open) {
                    $validator->errors()->add('vendor_id', 'The selected vendor is not currently accepting orders.');

                    return;
                }

                if ($this->input('fulfillment_type', 'pickup') === 'delivery' && ! $vendor->supports_delivery) {
                    $validator->errors()->add('fulfillment_type', 'The selected vendor does not support delivery.');
                }

                $itemIds = collect($this->input('items'))->pluck('food_item_id')->map(
                    static fn (mixed $id): int => (int) $id,
                );
                $availableItems = FoodItem::query()
                    ->where('vendor_id', $vendor->id)
                    ->where('is_available', true)
                    ->whereIn('id', $itemIds)
                    ->count();

                if ($availableItems !== $itemIds->unique()->count()) {
                    $validator->errors()->add(
                        'items',
                        'All order items must be available items from the selected vendor.',
                    );
                }
            },
        ];
    }
}
