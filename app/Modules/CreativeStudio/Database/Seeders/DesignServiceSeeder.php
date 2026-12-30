<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Database\Seeders;

use App\Modules\CreativeStudio\Models\DesignService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DesignServiceSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'Logo Design',
            'Poster & Flyer Design',
            'Business Card Design',
            'Presentation Slides Design',
            'CV & Resume Design',
            'Brochure & Infographic Design',
            'Document Formatting',
        ] as $name) {
            DesignService::query()->updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'description' => $name.' created by a verified creative designer.',
                    'is_active' => true,
                ],
            );
        }
    }
}
