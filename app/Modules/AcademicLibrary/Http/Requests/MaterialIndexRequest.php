<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MaterialIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $query = $this->query->all();
        if (! array_key_exists('auto_match', $query)) {
            return;
        }

        if ($query['auto_match'] === '' || $query['auto_match'] === null) {
            $this->query->remove('auto_match');

            return;
        }

        $this->merge([
            'auto_match' => $this->boolean('auto_match'),
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:255'],
            'university_id' => ['sometimes', 'integer', 'exists:universities,id'],
            'programme_id' => ['sometimes', 'integer', 'exists:programmes,id'],
            'course_id' => ['sometimes', 'integer', 'exists:courses,id'],
            'year_of_study' => ['sometimes', 'integer', 'min:1', 'max:127'],
            'auto_match' => ['sometimes', 'nullable', 'boolean'],
            'category_id' => ['sometimes', 'integer', 'exists:material_categories,id'],
            'academic_year' => ['sometimes', 'string', 'max:20'],
            'is_premium' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
