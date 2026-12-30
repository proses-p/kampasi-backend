<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Http\Requests;

use App\Modules\CreativeStudio\Models\DesignRequest;
use Illuminate\Foundation\Http\FormRequest;

class RequestDesignRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $designRequest = $this->route('designRequest');

        return $designRequest instanceof DesignRequest
            && ($this->user()?->can('requestRevision', $designRequest) ?? false);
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
