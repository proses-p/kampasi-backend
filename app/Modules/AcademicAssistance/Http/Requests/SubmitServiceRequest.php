<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Requests;

use App\Modules\AcademicAssistance\Models\ServiceRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ServiceRequest::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'university_id' => [
                'required',
                'integer',
                Rule::exists('universities', 'id')->where('is_active', true),
            ],
            'service_id' => [
                'required',
                'integer',
                Rule::exists('academic_services', 'id')->where('is_active', true),
            ],
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['required', 'string', 'max:20000'],
            'deadline' => ['nullable', 'date', 'after:now'],
            'attachments' => ['sometimes', 'array'],
            'attachments.*' => [
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,sav,zip',
                'max:25600',
            ],
        ];
    }
}
