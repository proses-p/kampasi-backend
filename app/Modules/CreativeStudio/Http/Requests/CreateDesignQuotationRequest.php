<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Http\Requests;

use App\Modules\CreativeStudio\Models\DesignRequest;
use Illuminate\Foundation\Http\FormRequest;

class CreateDesignQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $designRequest = $this->route('designRequest');

        return $designRequest instanceof DesignRequest
            && ($this->user()?->can('quote', $designRequest) ?? false);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'estimated_days' => ['required', 'integer', 'min:1', 'max:65535'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
