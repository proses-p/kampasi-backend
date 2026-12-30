<?php

declare(strict_types=1);

namespace App\Modules\Identity\Database\Seeders;

use App\Modules\Identity\Models\Role;
use Illuminate\Database\Seeder;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'admin' => 'Administrator',
            'student' => 'Student',
            'contributor' => 'Contributor',
            'academic_expert' => 'Academic Expert',
            'designer' => 'Designer',
            'vendor' => 'Vendor',
        ] as $name => $label) {
            Role::query()->updateOrCreate(['name' => $name], ['label' => $label]);
        }
    }
}
