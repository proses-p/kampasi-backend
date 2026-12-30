<?php

declare(strict_types=1);

namespace App\Modules\Universities\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdminApprovalRequest extends FormRequest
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
            'rejection_reason' => ['sometimes', 'required', 'string', 'max:5000'],
        ];
    }
}
