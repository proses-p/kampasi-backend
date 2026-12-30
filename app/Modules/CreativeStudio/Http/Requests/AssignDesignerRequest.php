<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignDesignerRequest extends FormRequest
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
            'designer_id' => [
                'required',
                'integer',
                Rule::exists('designers', 'id')
                    ->where('is_verified', true)
                    ->where('is_available', true),
            ],
        ];
    }
}
