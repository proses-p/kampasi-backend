<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $user = $this->user();
        $profile = $user?->studentProfile;

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'required',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->ignore($user?->getAuthIdentifier()),
            ],
        ];

        if ($profile !== null) {
            $universityId = $this->input('university_id', $profile->university_id);

            $rules += [
                'university_id' => [
                    'sometimes',
                    'required',
                    'integer',
                    Rule::exists('universities', 'id')
                        ->where('is_active', true)
                        ->where('status', 'approved'),
                ],
                'programme_id' => [
                    'sometimes',
                    'nullable',
                    'integer',
                    Rule::exists('programmes', 'id')
                        ->where('university_id', $universityId)
                        ->where('status', 'approved'),
                ],
                'registration_number' => ['sometimes', 'nullable', 'string', 'max:255'],
                'year_of_study' => ['sometimes', 'integer', 'between:1,5'],
            ];
        }

        return $rules;
    }
}
