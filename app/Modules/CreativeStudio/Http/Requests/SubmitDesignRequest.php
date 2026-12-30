<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Http\Requests;

use App\Modules\CreativeStudio\Models\DesignRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitDesignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', DesignRequest::class) ?? false;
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
                Rule::exists('design_services', 'id')->where('is_active', true),
            ],
            'title' => ['required', 'string', 'max:255'],
            'design_brief' => ['required', 'string', 'max:20000'],
            'deadline' => ['nullable', 'date', 'after:now'],
            'attachments' => ['sometimes', 'array'],
            'attachments.*' => [
                'file',
                'mimes:pdf,doc,docx,jpg,jpeg,png,svg,zip',
                'max:25600',
            ],
        ];
    }
}
