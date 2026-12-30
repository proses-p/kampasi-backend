<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\AcademicAssistance\Database\Seeders\AcademicServiceSeeder;
use App\Modules\AcademicLibrary\Database\Seeders\MaterialCategorySeeder;
use App\Modules\CreativeStudio\Database\Seeders\DesignServiceSeeder;
use App\Modules\FoodMarketplace\Database\Seeders\FoodMarketplaceSeeder;
use App\Modules\Identity\Database\Seeders\RolesSeeder;
use App\Modules\Payments\Database\Seeders\PlatformSettingsSeeder;
use App\Modules\Universities\Database\Seeders\MzumbeSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,
            MzumbeSeeder::class,
            MaterialCategorySeeder::class,
            AcademicServiceSeeder::class,
            DesignServiceSeeder::class,
            FoodMarketplaceSeeder::class,
            PlatformSettingsSeeder::class,
        ]);
    }
}
