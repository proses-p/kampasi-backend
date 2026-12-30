<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Models\Role;
use Illuminate\Support\Str;

class RegistrationService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function register(array $attributes): User
    {
        $user = User::create([
            'name' => $attributes['name'],
            'email' => $attributes['email'],
            'phone' => $attributes['phone'],
            'password' => $attributes['password'],
            'is_active' => true,
        ]);

        $role = Role::query()->where('name', $attributes['account_type'])->firstOrFail();
        $user->roles()->attach($role);

        if ($attributes['account_type'] === 'student') {
            $user->studentProfile()->create([
                'university_id' => $attributes['university_id'],
                'programme_id' => $attributes['programme_id'] ?? null,
                'year_of_study' => $attributes['year_of_study'],
            ]);
        } else {
            $businessName = $attributes['business_name'];
            $slug = Str::slug($businessName) ?: 'vendor';

            $user->vendorProfile()->create([
                'submitted_by' => $user->id,
                'university_id' => $attributes['university_id'],
                'business_name' => $businessName,
                'slug' => "{$slug}-{$user->id}",
                'location_on_campus' => $attributes['location_on_campus'],
                'contact_phone' => $user->phone,
                'is_verified' => false,
                'is_open' => true,
            ]);
        }

        return $user;
    }
}
