<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\FoodMarketplace\Database\Seeders\FoodMarketplaceSeeder;
use App\Modules\FoodMarketplace\Models\FoodCategory;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\Identity\Database\Seeders\RolesSeeder;
use App\Modules\Identity\Models\Role;
use App\Modules\Universities\Database\Seeders\MzumbeSeeder;
use App\Modules\Universities\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FoodMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_registers_categories_vendor_and_sample_menu(): void
    {
        $this->seed();

        $vendor = Vendor::query()->where('slug', 'maekani-cafeteria')->firstOrFail();
        $this->assertDatabaseCount('food_categories', 5);
        $this->assertDatabaseCount('food_items', 4);
        $this->assertTrue($vendor->is_verified);
        $this->assertSame(4, $vendor->foodItems()->count());
    }

    public function test_student_order_totals_are_server_calculated_and_vendor_status_flow_is_enforced(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class, FoodMarketplaceSeeder::class]);

        $vendor = Vendor::query()->where('slug', 'maekani-cafeteria')->firstOrFail();
        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $chickenRice = $vendor->foodItems()->where('name', 'Chicken and Rice')->firstOrFail();
        $tea = $vendor->foodItems()->where('name', 'Tea and Mandazi')->firstOrFail();

        $this->getJson('/api/v1/food/categories')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Meals & Rice']);
        $this->getJson('/api/v1/food/vendors?university_id='.$vendor->university_id.'&is_open=1')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'maekani-cafeteria');
        $this->getJson('/api/v1/food/vendors/'.$vendor->id)
            ->assertOk()
            ->assertJsonPath('data.food_items.0.category.id', $chickenRice->food_category_id);
        $this->getJson('/api/v1/food/items?search=Chicken&vendor_id='.$vendor->id)
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Chicken and Rice');

        $this->actingAs($student)->postJson('/api/v1/food/orders', [
            'vendor_id' => $vendor->id,
            'fulfillment_type' => 'delivery',
            'delivery_address' => 'Student Hall, Room 12',
            'items' => [['food_item_id' => $chickenRice->id, 'quantity' => 1]],
        ])->assertUnprocessable();

        $placedOrder = $this->actingAs($student)->postJson('/api/v1/food/orders', [
            'vendor_id' => $vendor->id,
            'fulfillment_type' => 'pickup',
            'payment_method' => 'mobile_money',
            'customer_notes' => 'Please pack separately.',
            'items' => [
                ['food_item_id' => $chickenRice->id, 'quantity' => 1],
                ['food_item_id' => $tea->id, 'quantity' => 2],
            ],
        ]);
        $placedOrder->assertCreated()
            ->assertJsonPath('data.status', FoodOrder::STATUS_PENDING)
            ->assertJsonPath('data.subtotal_amount', '12000.00')
            ->assertJsonPath('data.total_amount', '12000.00')
            ->assertJsonPath('data.items.1.item_name', 'Tea and Mandazi');

        $orderId = $placedOrder->json('data.id');
        $order = FoodOrder::query()->findOrFail($orderId);
        $this->assertMatchesRegularExpression('/^KMP-FD-\d{8,}$/', $order->order_number);

        $outsider = User::factory()->create();
        $this->actingAs($outsider)
            ->getJson("/api/v1/food/orders/{$orderId}")
            ->assertForbidden();
        $this->actingAs($student)
            ->getJson("/api/v1/food/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.student_id', $student->id);

        $vendorUser = $vendor->user;
        $this->actingAs($vendorUser)
            ->patchJson("/api/v1/food/vendor/orders/{$orderId}/status", ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.status', FoodOrder::STATUS_ACCEPTED);
        $this->actingAs($vendorUser)
            ->patchJson("/api/v1/food/vendor/orders/{$orderId}/status", ['status' => 'preparing'])
            ->assertOk()
            ->assertJsonPath('data.status', FoodOrder::STATUS_PREPARING);
        $this->actingAs($vendorUser)
            ->patchJson("/api/v1/food/vendor/orders/{$orderId}/status", ['status' => 'ready'])
            ->assertOk()
            ->assertJsonPath('data.status', FoodOrder::STATUS_READY);
        $this->actingAs($vendorUser)
            ->patchJson("/api/v1/food/vendor/orders/{$orderId}/status", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', FoodOrder::STATUS_COMPLETED);

        $this->actingAs($student)
            ->getJson('/api/v1/food/my-orders')
            ->assertOk()
            ->assertJsonPath('data.0.id', $orderId);
        $this->actingAs($vendorUser)
            ->getJson('/api/v1/food/vendor/orders?status=completed')
            ->assertOk()
            ->assertJsonPath('data.0.id', $orderId);
        $this->actingAs(User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail())
            ->getJson('/api/v1/food/admin/orders')
            ->assertOk()
            ->assertJsonPath('data.0.id', $orderId);

        $cancelledOrder = $this->actingAs($student)->postJson('/api/v1/food/orders', [
            'vendor_id' => $vendor->id,
            'items' => [['food_item_id' => $chickenRice->id, 'quantity' => 1]],
        ])->assertCreated();
        $this->patchJson('/api/v1/food/orders/'.$cancelledOrder->json('data.id').'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', FoodOrder::STATUS_CANCELLED);
    }

    public function test_vendor_item_management_uploads_public_images_and_admin_registers_vendor_roles(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class, FoodMarketplaceSeeder::class]);
        Storage::fake('public');

        $vendor = Vendor::query()->where('slug', 'maekani-cafeteria')->firstOrFail();
        $vendorUser = $vendor->user;
        $category = FoodCategory::query()->where('slug', 'snacks-bites')->firstOrFail();

        $createdItem = $this->actingAs($vendorUser)->post('/api/v1/food/vendor/items', [
            'food_category_id' => $category->id,
            'name' => 'Samosa',
            'description' => 'Fresh vegetable samosa.',
            'price' => '1500.00',
            'image' => UploadedFile::fake()->image('samosa.png', 10, 10),
        ]);
        $createdItem->assertCreated()->assertJsonPath('data.name', 'Samosa');
        $imagePath = $createdItem->json('data.image_path');
        $this->assertStringStartsWith('food-items/'.$vendor->id.'/', $imagePath);
        Storage::disk('public')->assertExists($imagePath);

        $itemId = $createdItem->json('data.id');
        $this->actingAs($vendorUser)
            ->patchJson("/api/v1/food/vendor/items/{$itemId}", [
                'name' => 'Large Samosa',
                'is_available' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_available', false)
            ->assertJsonPath('data.name', 'Large Samosa');
        $this->actingAs($vendorUser)->deleteJson("/api/v1/food/vendor/items/{$itemId}")->assertOk();
        Storage::disk('public')->assertMissing($imagePath);

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $newVendorUser = User::factory()->create();
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $registeredVendor = $this->actingAs($admin)->postJson('/api/v1/food/admin/vendors', [
            'user_id' => $newVendorUser->id,
            'university_id' => $university->id,
            'business_name' => 'Campus Juice Bar',
            'slug' => 'campus-juice-bar',
            'location_on_campus' => 'Student Centre',
            'contact_phone' => '+255700000009',
        ]);
        $registeredVendor->assertCreated()
            ->assertJsonPath('data.is_verified', true);
        $this->assertTrue($newVendorUser->fresh()->hasRole('vendor'));

        $this->actingAs($admin)
            ->getJson('/api/v1/food/admin/vendors')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'campus-juice-bar']);
    }

    public function test_contributor_vendor_submission_is_hidden_until_admin_verifies_it(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class, FoodMarketplaceSeeder::class]);
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $contributor = User::factory()->create();
        $contributor->roles()->attach(Role::query()->where('name', 'contributor')->firstOrFail());
        $vendorUser = User::factory()->create();

        $submission = $this->actingAs($contributor)->postJson('/api/v1/food/vendors/submit', [
            'owner_email' => $vendorUser->email,
            'university_id' => $university->id,
            'business_name' => 'Contributor Cafe',
            'slug' => 'contributor-cafe',
            'location_on_campus' => 'North Gate',
            'contact_phone' => '+255700000019',
        ])->assertCreated()
            ->assertJsonPath('data.is_verified', false)
            ->assertJsonPath('data.is_open', false);
        $vendorId = $submission->json('data.id');

        $this->assertDatabaseHas('vendors', [
            'id' => $vendorId,
            'submitted_by' => $contributor->id,
            'is_verified' => false,
        ]);
        $this->getJson('/api/v1/food/vendors?university_id='.$university->id)
            ->assertOk()
            ->assertJsonMissing(['slug' => 'contributor-cafe']);

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $this->actingAs($contributor)
            ->patchJson("/api/v1/food/admin/vendors/{$vendorId}/verify")
            ->assertForbidden();
        $this->actingAs($admin)
            ->patchJson("/api/v1/food/admin/vendors/{$vendorId}/verify")
            ->assertOk()
            ->assertJsonPath('data.is_verified', true);
        $this->getJson('/api/v1/food/vendors?university_id='.$university->id)
            ->assertOk()
            ->assertJsonFragment(['slug' => 'contributor-cafe']);
    }

    public function test_admin_can_reject_vendor_submission_with_a_reason(): void
    {
        $this->seed([RolesSeeder::class, MzumbeSeeder::class, FoodMarketplaceSeeder::class]);
        $university = University::query()->where('short_name', 'MU')->firstOrFail();
        $contributor = User::factory()->create();
        $contributor->roles()->attach(Role::query()->where('name', 'contributor')->firstOrFail());
        $vendorUser = User::factory()->create();
        $vendor = $this->actingAs($contributor)->postJson('/api/v1/food/vendors/submit', [
            'owner_email' => $vendorUser->email,
            'university_id' => $university->id,
            'business_name' => 'Needs Review Cafe',
            'slug' => 'needs-review-cafe',
            'location_on_campus' => 'South Gate',
            'contact_phone' => '+255700000020',
        ])->assertCreated()->json('data');

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $this->actingAs($admin)
            ->patchJson("/api/v1/food/admin/vendors/{$vendor['id']}/reject", [
                'rejection_reason' => 'Please provide a current campus operating permit.',
            ])
            ->assertOk()
            ->assertJsonPath('data.is_verified', false)
            ->assertJsonPath('data.rejection_reason', 'Please provide a current campus operating permit.');

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/pending-approvals')
            ->assertOk()
            ->assertJsonMissing(['id' => $vendor['id']]);
    }
}
