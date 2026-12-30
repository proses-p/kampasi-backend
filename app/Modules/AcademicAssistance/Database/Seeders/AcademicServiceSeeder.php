<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Database\Seeders;

use App\Modules\AcademicAssistance\Models\AcademicService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AcademicServiceSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'Research Topic Consultation',
            'Research Proposal Guidance',
            'Research Methodology Consultation',
            'Statistical & SPSS Analysis',
            'Referencing & Citation Guidance',
            'Proofreading & Document Formatting',
        ] as $name) {
            AcademicService::query()->updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'description' => $name.' provided by an academic expert.',
                    'is_active' => true,
                ],
            );
        }
    }
}
