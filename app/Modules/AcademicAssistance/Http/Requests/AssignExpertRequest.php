<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignExpertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'expert_id' => [
                'required',
                'integer',
                Rule::exists('experts', 'id')
                    ->where('is_verified', true)
                    ->where('is_available', true),
            ],
        ];
    }
}
