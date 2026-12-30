<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Requests;

use App\Modules\AcademicAssistance\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;

class RespondQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof Quotation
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
