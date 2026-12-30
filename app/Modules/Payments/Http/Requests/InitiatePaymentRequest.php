<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InitiatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isSubscription = in_array($this->input('payable_type'), [
            'PremiumSubscription',
            'premium_subscription',
        ], true);

        return [
            'payable_type' => [
                'required',
                Rule::in([
                    'ServiceRequest',
                    'DesignRequest',
                    'FoodOrder',
                    'PremiumSubscription',
                    'service_request',
                    'design_request',
                    'food_order',
                    'premium_subscription',
                ]),
            ],
            'payable_id' => [$isSubscription ? 'nullable' : 'required', 'integer', 'min:1'],
            'method' => ['required', 'in:mobile_money,cash'],
            'provider' => [
                Rule::requiredIf($this->input('method') === 'mobile_money'),
                'nullable',
                Rule::in(['mpesa', 'tigopesa', 'airtelmoney', 'halopesa', 'cash']),
            ],
            'phone_number' => [
                Rule::requiredIf($this->input('method') === 'mobile_money'),
                'nullable',
                'string',
                'max:30',
            ],
        ];
    }
}
