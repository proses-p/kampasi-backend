<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'account_type' => $this->input('account_type', 'student'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $accountType = $this->input('account_type');

        return [
            'account_type' => ['required', Rule::in(['student', 'vendor'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:255', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'university_id' => ['required', 'integer', 'exists:universities,id'],
            'programme_id' => [
                Rule::excludeIf($accountType !== 'student'),
                'nullable',
                'integer',
                'exists:programmes,id',
            ],
            'year_of_study' => [
                Rule::excludeIf($accountType !== 'student'),
                'required',
                'integer',
                'min:1',
                'max:5',
            ],
            'business_name' => [
                Rule::excludeIf($accountType !== 'vendor'),
                'required',
                'string',
                'max:255',
            ],
            'location_on_campus' => [
                Rule::excludeIf($accountType !== 'vendor'),
                'required',
                'string',
                'max:255',
            ],
        ];
    }
}
