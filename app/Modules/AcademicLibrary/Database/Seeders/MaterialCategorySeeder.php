<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Database\Seeders;

use App\Modules\AcademicLibrary\Models\MaterialCategory;
use Illuminate\Database\Seeder;

class MaterialCategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'past-examination-papers' => [
                'name' => 'Past Examination Papers',
                'description' => 'Past examination papers for academic practice.',
            ],
            'lecture-notes' => [
                'name' => 'Lecture Notes',
                'description' => 'Course lecture notes and related materials.',
            ],
            'study-guides' => [
                'name' => 'Study Guides',
                'description' => 'Guides and resources to support student study.',
            ],
            'reference-documents' => [
                'name' => 'Reference Documents',
                'description' => 'Reference documents for academic subjects.',
            ],
        ] as $slug => $category) {
            MaterialCategory::query()->updateOrCreate(
                ['slug' => $slug],
                $category,
            );
        }
    }
}
