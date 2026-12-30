<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reject', $this->route('material')) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'rejection_reason' => ['required', 'string', 'max:5000'],
        ];
    }
}
