<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterExpertRequest extends FormRequest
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
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
                Rule::unique('experts', 'user_id'),
            ],
            'specialization' => ['required', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:10000'],
            'qualifications' => ['nullable', 'string', 'max:255'],
        ];
    }
}
