<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('university_id')->constrained()->restrictOnDelete();
            $table->string('business_name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('location_on_campus');
            $table->string('contact_phone');
            $table->time('opening_time')->nullable();
            $table->time('closing_time')->nullable();
            $table->boolean('is_open')->default(true);
            $table->boolean('is_verified')->default(false);
            $table->boolean('supports_delivery')->default(false);
            $table->decimal('delivery_fee', 10, 2)->default(0.00);
            $table->decimal('rating_avg', 3, 2)->default(0.00);
            $table->timestamps();
            $table->index(['university_id', 'is_verified', 'is_open']);
        });

        Schema::create('food_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('food_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('food_category_id')->constrained()->restrictOnDelete();
            $table->string('name')->index();
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->unsignedSmallInteger('preparation_minutes')->default(15);
            $table->string('image_path')->nullable();
            $table->boolean('is_available')->default(true)->index();
            $table->timestamps();
            $table->index(['vendor_id', 'is_available']);
            $table->index('food_category_id');
        });

        Schema::create('food_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_number')->unique();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('university_id')->constrained()->restrictOnDelete();
            $table->string('fulfillment_type')->default('pickup');
            $table->string('delivery_address')->nullable();
            $table->text('customer_notes')->nullable();
            $table->decimal('subtotal_amount', 10, 2);
            $table->decimal('delivery_fee', 10, 2)->default(0.00);
            $table->decimal('total_amount', 10, 2);
            $table->string('payment_method')->default('cash');
            $table->string('payment_status')->default('unpaid');
            $table->string('status')->default('pending')->index();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
            $table->index(['vendor_id', 'status', 'created_at']);
            $table->index('university_id');
        });

        Schema::create('food_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('food_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('food_item_id')->constrained()->restrictOnDelete();
            $table->string('item_name');
            $table->decimal('unit_price', 10, 2);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('total_price', 10, 2);
            $table->timestamps();
            $table->index('food_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_order_items');
        Schema::dropIfExists('food_orders');
        Schema::dropIfExists('food_items');
        Schema::dropIfExists('food_categories');
        Schema::dropIfExists('vendors');
    }
};
