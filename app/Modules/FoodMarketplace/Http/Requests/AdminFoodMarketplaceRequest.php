<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdminFoodMarketplaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
