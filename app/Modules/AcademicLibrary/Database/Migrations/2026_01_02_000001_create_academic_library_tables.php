<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('academic_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('university_id')->constrained()->cascadeOnDelete();
            $table->foreignId('programme_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('material_categories')->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->string('title')->index();
            $table->text('description')->nullable();
            $table->string('academic_year')->nullable();
            $table->string('file_path');
            $table->string('file_name');
            $table->string('file_type');
            $table->unsignedBigInteger('file_size');
            $table->boolean('is_premium')->default(false);
            $table->string('status')->default('pending')->index();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('downloads_count')->default(0);
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['university_id', 'programme_id', 'course_id']);
            $table->index('course_id');
            $table->index('category_id');
            $table->index('uploaded_by');
            $table->index('approved_by');
        });

        Schema::create('material_downloads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('material_id')->constrained('academic_materials')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('downloaded_at');
            $table->index('material_id');
            $table->index(['user_id', 'downloaded_at']);
        });

        Schema::create('material_favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('material_id')->constrained('academic_materials')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['material_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_favorites');
        Schema::dropIfExists('material_downloads');
        Schema::dropIfExists('academic_materials');
        Schema::dropIfExists('material_categories');
    }
};
