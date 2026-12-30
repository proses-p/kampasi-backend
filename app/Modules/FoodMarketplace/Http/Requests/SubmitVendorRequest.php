<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Requests;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SubmitVendorRequest extends RegisterVendorRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->hasRole('admin') || $user->hasRole('contributor'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $user = $this->user();
        $isContributor = $user?->hasRole('contributor') && ! $user->hasRole('admin');
        $rules['user_id'] = $isContributor
            ? ['prohibited']
            : ['nullable', 'integer', 'exists:users,id', Rule::unique('vendors', 'user_id')];
        $rules['owner_email'] = [
            $isContributor ? 'required' : 'required_without:user_id',
            'email',
            'max:255',
            'exists:users,email',
        ];

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $email = $this->input('owner_email');
            if ($email && ! $this->input('user_id')
                && User::query()->where('email', $email)->whereHas('vendorProfile')->exists()) {
                $validator->errors()->add('owner_email', 'This account already has a vendor profile.');
            }
        });
    }
}
