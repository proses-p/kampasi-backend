<?php

declare(strict_types=1);

namespace App\Modules\Universities\Database\Seeders;

use App\Models\User;
use App\Modules\Identity\Models\Role;
use App\Modules\Universities\Models\Course;
use App\Modules\Universities\Models\Programme;
use App\Modules\Universities\Models\University;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MzumbeSeeder extends Seeder
{
    public function run(): void
    {
        $university = University::query()->updateOrCreate(
            ['short_name' => 'MU'],
            [
                'name' => 'Mzumbe University',
                'location' => 'Morogoro',
                'is_active' => true,
                'status' => University::STATUS_APPROVED,
                'submitted_by' => null,
            ],
        );

        $programmes = [
            'ITS' => [
                'name' => 'BSc. Information Technology and Systems',
                'courses' => [
                    ['Introduction to Computing', 'ITS101', 1, 1],
                    ['Programming Fundamentals', 'ITS102', 1, 2],
                    ['Database Systems', 'ITS201', 2, 1],
                    ['Systems Analysis and Design', 'ITS202', 2, 2],
                ],
            ],
            'BBA' => [
                'name' => 'Bachelor of Business Administration',
                'courses' => [
                    ['Principles of Management', 'BBA101', 1, 1],
                    ['Business Communication', 'BBA102', 1, 2],
                    ['Marketing Management', 'BBA201', 2, 1],
                    ['Financial Management', 'BBA202', 2, 2],
                ],
            ],
            'LLB' => [
                'name' => 'Bachelor of Laws',
                'courses' => [
                    ['Introduction to Law', 'LLB101', 1, 1],
                    ['Constitutional Law', 'LLB102', 1, 2],
                    ['Law of Contract', 'LLB201', 2, 1],
                    ['Criminal Law', 'LLB202', 2, 2],
                ],
            ],
        ];

        foreach ($programmes as $code => $details) {
            $programme = $university->programmes()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $details['name'],
                    'duration_years' => 3,
                    'status' => Programme::STATUS_APPROVED,
                    'submitted_by' => null,
                ],
            );

            foreach ($details['courses'] as [$name, $courseCode, $year, $semester]) {
                $programme->courses()->updateOrCreate(
                    ['code' => $courseCode],
                    [
                        'name' => $name,
                        'year_of_study' => $year,
                        'semester' => $semester,
                        'status' => Course::STATUS_APPROVED,
                        'submitted_by' => null,
                    ],
                );
            }
        }

        $adminEmail = trim((string) env('ADMIN_EMAIL', ''));
        $adminPassword = (string) env('ADMIN_PASSWORD', '');
        if ($adminEmail === '' || $adminPassword === '') {
            $this->command?->info('Admin user was not seeded. Run `php artisan kampasi:create-admin` to create one securely.');

            return;
        }

        $admin = User::query()->updateOrCreate(
            ['email' => $adminEmail],
            [
                'name' => trim((string) env('ADMIN_NAME', '')) ?: 'Kampasi Admin',
                'phone' => null,
                'password' => Hash::make($adminPassword),
                'is_active' => true,
            ],
        );

        $adminRole = Role::query()->where('name', 'admin')->firstOrFail();
        $admin->roles()->syncWithoutDetaching([$adminRole->id]);
    }
}
