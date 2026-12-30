<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Http\Requests;

use App\Modules\CreativeStudio\Models\DesignQuotation;
use Illuminate\Foundation\Http\FormRequest;

class RespondDesignQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof DesignQuotation
            && ($this->user()?->can('respondToQuotation', $quotation) ?? false);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:accepted,rejected'],
        ];
    }
}
