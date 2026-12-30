<?php

declare(strict_types=1);

namespace App\Modules\Universities\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CoursesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'year_of_study' => ['sometimes', 'integer', 'min:1', 'max:127'],
            'semester' => ['sometimes', 'integer', 'min:1', 'max:127'],
        ];
    }
}
