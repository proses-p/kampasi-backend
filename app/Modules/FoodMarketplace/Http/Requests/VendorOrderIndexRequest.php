<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VendorOrderIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->vendorProfile()->exists() ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'sometimes',
                'string',
                'in:pending,accepted,preparing,ready,completed,rejected,cancelled',
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
