<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterVendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
                Rule::unique('vendors', 'user_id'),
            ],
            'university_id' => [
                'required',
                'integer',
                Rule::exists('universities', 'id')
                    ->where('is_active', true)
                    ->where('status', 'approved'),
            ],
            'business_name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('vendors', 'slug')],
            'description' => ['nullable', 'string', 'max:10000'],
            'location_on_campus' => ['required', 'string', 'max:255'],
            'contact_phone' => ['required', 'string', 'max:255'],
            'opening_time' => ['nullable', 'date_format:H:i'],
            'closing_time' => ['nullable', 'date_format:H:i'],
            'supports_delivery' => ['sometimes', 'boolean'],
            'delivery_fee' => ['sometimes', 'numeric', 'min:0', 'max:99999999.99'],
        ];
    }
}
