<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Requests;

use App\Modules\FoodMarketplace\Models\FoodOrder;
use Illuminate\Foundation\Http\FormRequest;

class FoodOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $foodOrder = $this->route('foodOrder');

        return $foodOrder instanceof FoodOrder
            && ($this->user()?->can('manageStatus', $foodOrder) ?? false);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:accepted,preparing,ready,completed,rejected'],
            'rejection_reason' => ['required_if:status,rejected', 'nullable', 'string', 'max:5000'],
        ];
    }
}
