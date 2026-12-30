<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Requests;

use App\Modules\AcademicAssistance\Models\ServiceRequest;
use Illuminate\Foundation\Http\FormRequest;

class RequestRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $serviceRequest = $this->route('serviceRequest');

        return $serviceRequest instanceof ServiceRequest
            && ($this->user()?->can('requestRevision', $serviceRequest) ?? false);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'feedback' => ['required', 'string', 'max:10000'],
        ];
    }
}
