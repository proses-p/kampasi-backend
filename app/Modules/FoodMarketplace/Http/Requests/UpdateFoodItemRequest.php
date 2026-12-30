<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Requests;

use App\Modules\FoodMarketplace\Models\FoodItem;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFoodItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $foodItem = $this->route('foodItem');
        $ability = $this->has('is_available') ? 'toggleAvailability' : 'update';

        return $foodItem instanceof FoodItem
            && ($this->user()?->can($ability, $foodItem) ?? false);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'food_category_id' => ['sometimes', 'integer', 'exists:food_categories,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'price' => ['sometimes', 'numeric', 'gt:0', 'max:99999999.99'],
            'preparation_minutes' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'is_available' => ['sometimes', 'boolean'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
