<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdminServiceRequestIndexRequest extends FormRequest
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
        return [
            'status' => [
                'sometimes',
                'string',
                'in:submitted,assigned,quoted,accepted,in_progress,delivered,revision_requested,completed,cancelled',
            ],
            'service_id' => ['sometimes', 'integer', 'exists:academic_services,id'],
            'university_id' => ['sometimes', 'integer', 'exists:universities,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
