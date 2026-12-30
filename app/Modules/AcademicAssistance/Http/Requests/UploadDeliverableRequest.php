<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Requests;

use App\Modules\AcademicAssistance\Models\ServiceRequest;
use Illuminate\Foundation\Http\FormRequest;

class UploadDeliverableRequest extends FormRequest
{
    public function authorize(): bool
    {
        $serviceRequest = $this->route('serviceRequest');

        return $serviceRequest instanceof ServiceRequest
            && ($this->user()?->can('uploadDeliverable', $serviceRequest) ?? false);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,sav,zip',
                'max:25600',
            ],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
