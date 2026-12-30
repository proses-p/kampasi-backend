<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FoodItemIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'university_id' => ['sometimes', 'integer', 'exists:universities,id'],
            'food_category_id' => ['sometimes', 'integer', 'exists:food_categories,id'],
            'vendor_id' => ['sometimes', 'integer', 'exists:vendors,id'],
            'search' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
