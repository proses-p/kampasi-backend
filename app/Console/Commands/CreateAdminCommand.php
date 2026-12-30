<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Identity\Models\Role;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

#[Signature('kampasi:create-admin')]
#[Description('Create a Kampasi administrator interactively')]
class CreateAdminCommand extends Command
{
    public function handle(): int
    {
        $attributes = [
            'name' => trim((string) $this->ask('Name')),
            'email' => trim((string) $this->ask('Email')),
            'phone' => trim((string) $this->ask('Phone (optional)')),
            'password' => (string) $this->secret('Password (minimum 12 characters)'),
        ];
        $attributes['phone'] = $attributes['phone'] !== '' ? $attributes['phone'] : null;

        $validator = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:255', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:12'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = DB::transaction(function () use ($attributes): User {
            $user = User::query()->create([
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'phone' => $attributes['phone'],
                'password' => Hash::make($attributes['password']),
                'is_active' => true,
            ]);

            $adminRole = Role::query()->firstOrCreate(
                ['name' => 'admin'],
                ['label' => 'Administrator'],
            );
            $user->roles()->attach($adminRole->id);

            return $user;
        });

        $this->info("Administrator account created for {$admin->email}.");

        return self::SUCCESS;
    }
}
