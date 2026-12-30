<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\FoodMarketplace\Database\Seeders\FoodMarketplaceSeeder;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\Identity\Database\Seeders\RolesSeeder;
use App\Modules\Identity\Models\Role;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Payments\Models\Commission;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PlatformSetting;
use App\Modules\Reviews\Models\Review;
use App\Modules\Universities\Database\Seeders\MzumbeSeeder;
use App\Modules\Universities\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentsReviewsNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_money_payment_completion_is_idempotent_and_updates_business_records(): void
    {
        $this->seedPlatform();
        config(['kampasi.payments.webhook_secret' => 'test-webhook-secret']);
        PlatformSetting::query()->create([
            'key' => 'food_marketplace',
            'value' => '7.5',
            'group' => 'commission_rates',
        ]);

        [$student, $vendor, $order] = $this->placeOrder();
        $payment = $this->actingAs($student)->postJson('/api/v1/payments/initiate', [
            'payable_type' => 'FoodOrder',
            'payable_id' => $order->id,
            'method' => 'mobile_money',
            'provider' => 'mpesa',
            'phone_number' => '+255700000001',
        ])->assertCreated()
            ->assertJsonPath('data.status', Payment::STATUS_PROCESSING)
            ->json('data');

        $this->postJson('/api/v1/payments/webhook/mobile-money', [
            'reference' => $payment['reference'],
            'status' => Payment::STATUS_COMPLETED,
            'gateway_reference' => $payment['gateway_reference'],
            'amount' => $payment['amount'],
            'currency' => 'TZS',
        ])->assertForbidden();

        $callback = [
            'reference' => $payment['reference'],
            'status' => Payment::STATUS_COMPLETED,
            'gateway_reference' => $payment['gateway_reference'],
            'amount' => $payment['amount'],
            'currency' => 'TZS',
        ];
        $this->withHeader('X-Webhook-Secret', 'test-webhook-secret')
            ->postJson('/api/v1/payments/webhook/mobile-money', $callback)
            ->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_COMPLETED);
        $this->actingAs($student)
            ->postJson('/api/v1/payments/sandbox/simulate-success/'.$payment['id'])
            ->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_COMPLETED);

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertDatabaseCount('commissions', 1);
        $this->assertSame('7.50', Commission::query()->firstOrFail()->commission_rate);
        $this->assertDatabaseCount('platform_notifications', 2);
        $this->assertSame(5, Payment::query()->findOrFail($payment['id'])->transactions()->count());
        $this->assertSame($vendor->user_id, Commission::query()->firstOrFail()->provider_user_id);
    }

    public function test_admin_cash_confirmation_records_an_audit_log(): void
    {
        $this->seedPlatform();
        [$student, , $order] = $this->placeOrder();
        $payment = $this->actingAs($student)->postJson('/api/v1/payments/initiate', [
            'payable_type' => 'food_order',
            'payable_id' => $order->id,
            'method' => 'cash',
        ])->assertCreated()
            ->json('data');

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $this->actingAs($admin)
            ->patchJson('/api/v1/payments/admin/'.$payment['id'].'/confirm-cash')
            ->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_COMPLETED);

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'payment.cash_confirmed',
            'auditable_type' => Payment::class,
            'auditable_id' => $payment['id'],
            'user_id' => $admin->id,
        ]);
    }

    public function test_contributors_cannot_access_financial_or_audit_administration_endpoints(): void
    {
        $this->seedPlatform();
        [$student, , $order] = $this->placeOrder();
        $payment = $this->actingAs($student)->postJson('/api/v1/payments/initiate', [
            'payable_type' => 'FoodOrder',
            'payable_id' => $order->id,
            'method' => 'cash',
        ])->assertCreated()->json('data');
        $contributor = User::factory()->create();
        $contributor->roles()->attach(Role::query()->where('name', 'contributor')->firstOrFail());

        $this->actingAs($contributor)
            ->getJson('/api/v1/payments/admin/all')
            ->assertForbidden();
        $this->getJson('/api/v1/payments/admin/commissions')->assertForbidden();
        $this->patchJson('/api/v1/payments/admin/'.$payment['id'].'/confirm-cash')->assertForbidden();
        $this->getJson('/api/v1/admin/dashboard/summary')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $this->actingAs($admin)
            ->patchJson('/api/v1/payments/admin/'.$payment['id'].'/confirm-cash')
            ->assertOk();
        $this->getJson('/api/v1/admin/audit-logs?action=payment.cash_confirmed')
            ->assertOk()
            ->assertJsonFragment(['action' => 'payment.cash_confirmed']);
    }

    public function test_premium_subscription_payment_uses_platform_price_and_sets_expiry(): void
    {
        $this->seedPlatform();
        PlatformSetting::query()->updateOrCreate(
            ['key' => 'premium_monthly_price'],
            ['value' => '4200', 'group' => 'general'],
        );
        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $student->studentProfile()->create([
            'university_id' => University::query()->where('short_name', 'MU')->value('id'),
        ]);
        $payment = $this->actingAs($student)->postJson('/api/v1/payments/initiate', [
            'payable_type' => 'PremiumSubscription',
            'method' => 'cash',
        ])->assertCreated()
            ->assertJsonPath('data.amount', '4200.00')
            ->json('data');

        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $this->actingAs($admin)
            ->patchJson('/api/v1/payments/admin/'.$payment['id'].'/confirm-cash')
            ->assertOk();

        $profile = $student->fresh()->studentProfile;
        $this->assertTrue($profile->is_premium);
        $this->assertTrue($profile->premium_expires_at->isFuture());
        $this->assertSame('premium_subscription', Commission::query()->firstOrFail()->module);
        $this->assertSame('100.00', Commission::query()->firstOrFail()->commission_rate);
        $this->assertNull(Commission::query()->firstOrFail()->provider_user_id);
    }

    public function test_completed_food_order_can_be_reviewed_and_notification_reads_are_user_scoped(): void
    {
        $this->seedPlatform();
        [$student, $vendor, $order] = $this->placeOrder();
        $order->update(['status' => FoodOrder::STATUS_COMPLETED]);

        $this->actingAs($student)->postJson('/api/v1/reviews', [
            'reviewable_type' => 'food_order',
            'reviewable_id' => $order->id,
            'rating' => 4,
            'comment' => 'Quick pickup.',
        ])->assertCreated()
            ->assertJsonPath('data.reviewee_user_id', $vendor->user_id);
        $this->assertSame('4.00', $vendor->fresh()->rating_avg);
        $this->assertDatabaseCount('reviews', 1);

        $this->actingAs($student)->postJson('/api/v1/reviews', [
            'reviewable_type' => 'food_order',
            'reviewable_id' => $order->id,
            'rating' => 5,
        ])->assertStatus(409);
        $this->getJson('/api/v1/reviews/provider/'.$vendor->user_id)
            ->assertOk()
            ->assertJsonPath('data.0.student.name', $student->name);

        $notification = app(NotificationService::class)->notify(
            $student,
            'Review received',
            'A test notification.',
            'system',
        );
        $outsider = User::factory()->create();
        $this->actingAs($outsider)
            ->patchJson('/api/v1/notifications/'.$notification->id.'/read')
            ->assertNotFound();
        $this->actingAs($student)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);
        $this->patchJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('updated_count', 1);
        $this->getJson('/api/v1/notifications')
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($student)->getJson('/api/v1/admin/dashboard/summary')->assertForbidden();
        $admin = User::query()->where('email', 'admin@kampasi.co.tz')->firstOrFail();
        $this->actingAs($admin)
            ->getJson('/api/v1/admin/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.food_orders', 1)
            ->assertJsonPath('data.active_food_orders', 0)
            ->assertJsonPath('data.total_students', 1);

        $this->assertSame(1, Review::query()->count());
    }

    /**
     * @return array{User, Vendor, FoodOrder}
     */
    private function placeOrder(): array
    {
        $vendor = Vendor::query()->where('slug', 'maekani-cafeteria')->firstOrFail();
        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $foodItem = $vendor->foodItems()->firstOrFail();

        $orderResponse = $this->actingAs($student)->postJson('/api/v1/food/orders', [
            'vendor_id' => $vendor->id,
            'items' => [['food_item_id' => $foodItem->id, 'quantity' => 1]],
        ])->assertCreated();

        return [
            $student,
            $vendor,
            FoodOrder::query()->findOrFail($orderResponse->json('data.id')),
        ];
    }

    private function seedPlatform(): void
    {
        $this->seed([
            RolesSeeder::class,
            MzumbeSeeder::class,
            FoodMarketplaceSeeder::class,
        ]);
    }
}
