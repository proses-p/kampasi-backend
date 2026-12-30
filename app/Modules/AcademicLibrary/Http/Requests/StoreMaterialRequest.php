<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Http\Requests;

use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use App\Modules\Universities\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AcademicMaterial::class) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'university_id' => ['required', 'integer', 'exists:universities,id'],
            'programme_id' => ['nullable', 'integer', 'exists:programmes,id'],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'category_id' => ['required', 'integer', 'exists:material_categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'is_premium' => ['sometimes', 'boolean'],
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,ppt,pptx', 'max:20480'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $course = Course::query()->with('programme')->find($this->integer('course_id'));
                if ($course === null || (int) $this->input('university_id') !== (int) $course->programme->university_id) {
                    $validator->errors()->add('course_id', 'The selected course must belong to the selected university.');

                    return;
                }

                if ($this->filled('programme_id') && (int) $this->input('programme_id') !== $course->programme_id) {
                    $validator->errors()->add('programme_id', 'The selected programme must contain the selected course.');
                }
            },
        ];
    }
}
