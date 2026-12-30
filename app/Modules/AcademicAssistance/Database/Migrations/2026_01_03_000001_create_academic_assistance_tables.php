<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_services', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description');
            $table->decimal('starting_price', 10, 2)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('experts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('specialization')->index();
            $table->text('bio')->nullable();
            $table->string('qualifications')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_available')->default(true);
            $table->decimal('rating_avg', 3, 2)->default(0.00);
            $table->timestamps();
            $table->index(['is_verified', 'is_available']);
        });

        Schema::create('service_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_code')->unique();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('university_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained('academic_services')->restrictOnDelete();
            $table->foreignId('assigned_expert_id')->nullable()->constrained('experts')->nullOnDelete();
            $table->string('title');
            $table->text('instructions');
            $table->timestamp('deadline')->nullable();
            $table->string('status')->default('submitted')->index();
            $table->decimal('agreed_price', 10, 2)->nullable();
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
            $table->index(['assigned_expert_id', 'status']);
            $table->index(['university_id', 'service_id']);
        });

        Schema::create('request_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->string('file_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size');
            $table->timestamps();
            $table->index('uploaded_by');
        });

        Schema::create('quotations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expert_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->unsignedSmallInteger('estimated_days');
            $table->text('notes')->nullable();
            $table->string('status')->default('pending')->index();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['service_request_id', 'created_at']);
            $table->index('expert_id');
        });

        Schema::create('service_deliverables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expert_id')->constrained()->cascadeOnDelete();
            $table->string('file_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size');
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->timestamps();
            $table->index(['service_request_id', 'version']);
            $table->index('expert_id');
        });

        Schema::create('service_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->text('feedback');
            $table->string('status')->default('open')->index();
            $table->timestamps();
            $table->index(['service_request_id', 'status']);
            $table->index('requested_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_revisions');
        Schema::dropIfExists('service_deliverables');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('request_attachments');
        Schema::dropIfExists('service_requests');
        Schema::dropIfExists('experts');
        Schema::dropIfExists('academic_services');
    }
};
