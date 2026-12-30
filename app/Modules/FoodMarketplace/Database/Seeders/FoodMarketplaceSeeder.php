<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Database\Seeders;

use App\Models\User;
use App\Modules\FoodMarketplace\Models\FoodCategory;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\Identity\Models\Role;
use App\Modules\Universities\Models\University;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FoodMarketplaceSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [];
        foreach ([
            'Meals & Rice',
            'Snacks & Bites',
            'Drinks & Juices',
            'Breakfast',
            'Fast Food',
        ] as $name) {
            $categories[$name] = FoodCategory::query()->updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name],
            );
        }

        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $vendorUser = User::query()->firstOrCreate(
            ['email' => 'maekani@example.test'],
            [
                'name' => 'Maekani Cafeteria',
                'phone' => '+255700000004',
                'password' => Hash::make(Str::password(64)),
                'is_active' => true,
            ],
        );
        $vendor = Vendor::query()->updateOrCreate(
            ['slug' => 'maekani-cafeteria'],
            [
                'user_id' => $vendorUser->id,
                'university_id' => $university->id,
                'business_name' => 'Maekani Cafeteria',
                'description' => 'Fresh meals and snacks on the Mzumbe University campus.',
                'location_on_campus' => 'Maekani Cafeteria, Mzumbe',
                'contact_phone' => '+255700000004',
                'opening_time' => '07:00',
                'closing_time' => '20:00',
                'is_open' => true,
                'is_verified' => true,
                'supports_delivery' => false,
                'delivery_fee' => 0,
            ],
        );

        $vendorRole = Role::query()->where('name', 'vendor')->firstOrFail();
        $vendorUser->roles()->syncWithoutDetaching([$vendorRole->id]);

        foreach ([
            [
                'name' => 'Chicken and Rice',
                'description' => 'Grilled chicken served with rice.',
                'price' => '8000.00',
                'food_category_id' => $categories['Meals & Rice']->id,
                'preparation_minutes' => 20,
            ],
            [
                'name' => 'Chips Mayai',
                'description' => 'French fries cooked with eggs.',
                'price' => '5000.00',
                'food_category_id' => $categories['Fast Food']->id,
                'preparation_minutes' => 15,
            ],
            [
                'name' => 'Fresh Passion Juice',
                'description' => 'Freshly blended passion fruit juice.',
                'price' => '2500.00',
                'food_category_id' => $categories['Drinks & Juices']->id,
                'preparation_minutes' => 5,
            ],
            [
                'name' => 'Tea and Mandazi',
                'description' => 'A cup of tea served with mandazi.',
                'price' => '2000.00',
                'food_category_id' => $categories['Breakfast']->id,
                'preparation_minutes' => 10,
            ],
        ] as $item) {
            $vendor->foodItems()->updateOrCreate(
                ['name' => $item['name']],
                $item + ['is_available' => true, 'image_path' => null],
            );
        }
    }
}
