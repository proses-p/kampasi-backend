<?php

declare(strict_types=1);

namespace App\Modules\Universities\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->hasRole('admin') || $user->hasRole('contributor'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $programme = $this->route('programme');

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('courses', 'code')->where('programme_id', $programme->id),
            ],
            'year_of_study' => ['required', 'integer', 'min:1', 'max:127'],
            'semester' => ['required', 'integer', 'min:1', 'max:127'],
        ];
    }
}
