<?php

declare(strict_types=1);

namespace App\Modules\Universities\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContributorEntriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->hasRole('admin') || $user->hasRole('contributor'));
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
