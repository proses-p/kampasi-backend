<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Http\Requests;

use App\Modules\CreativeStudio\Models\DesignRequest;
use Illuminate\Foundation\Http\FormRequest;

class UploadDesignDeliverableRequest extends FormRequest
{
    public function authorize(): bool
    {
        $designRequest = $this->route('designRequest');

        return $designRequest instanceof DesignRequest
            && ($this->user()?->can('uploadDeliverable', $designRequest) ?? false);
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
                'mimes:pdf,doc,docx,jpg,jpeg,png,svg,zip',
                'max:25600',
            ],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
