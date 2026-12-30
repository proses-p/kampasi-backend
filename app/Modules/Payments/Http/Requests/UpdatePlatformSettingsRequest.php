<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePlatformSettingsRequest extends FormRequest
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
            'settings' => [
                'sometimes',
                'array:premium_monthly_price,support_phone,support_email,maintenance_mode',
            ],
            'settings.premium_monthly_price' => ['sometimes', 'numeric', 'min:0'],
            'settings.support_phone' => ['sometimes', 'string', 'max:30'],
            'settings.support_email' => ['sometimes', 'email', 'max:255'],
            'settings.maintenance_mode' => ['sometimes', 'boolean'],
            'commission_rates' => [
                'sometimes',
                'array:academic_assistance,creative_studio,food_marketplace,premium_subscription',
            ],
            'commission_rates.academic_assistance' => ['sometimes', 'numeric', 'between:0,100'],
            'commission_rates.creative_studio' => ['sometimes', 'numeric', 'between:0,100'],
            'commission_rates.food_marketplace' => ['sometimes', 'numeric', 'between:0,100'],
            'commission_rates.premium_subscription' => ['sometimes', 'numeric', 'between:0,100'],
        ];
    }
}
