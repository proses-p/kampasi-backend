<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_services', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description');
            $table->decimal('starting_price', 10, 2)->nullable();
            $table->unsignedTinyInteger('max_revisions')->default(2);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('designers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('specialty')->index();
            $table->string('portfolio_url')->nullable();
            $table->text('bio')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_available')->default(true);
            $table->decimal('rating_avg', 3, 2)->default(0.00);
            $table->timestamps();
            $table->index(['is_verified', 'is_available']);
        });

        Schema::create('design_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_code')->unique();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('university_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained('design_services')->restrictOnDelete();
            $table->foreignId('assigned_designer_id')->nullable()->constrained('designers')->nullOnDelete();
            $table->string('title');
            $table->text('design_brief');
            $table->timestamp('deadline')->nullable();
            $table->string('status')->default('submitted')->index();
            $table->decimal('agreed_price', 10, 2)->nullable();
            $table->unsignedTinyInteger('revisions_used')->default(0);
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
            $table->index(['assigned_designer_id', 'status']);
            $table->index(['university_id', 'service_id']);
        });

        Schema::create('design_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('design_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->string('file_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size');
            $table->timestamps();
            $table->index('uploaded_by');
        });

        Schema::create('design_quotations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('design_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('designer_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->unsignedSmallInteger('estimated_days');
            $table->text('notes')->nullable();
            $table->string('status')->default('pending')->index();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['design_request_id', 'created_at']);
            $table->index('designer_id');
        });

        Schema::create('design_deliverables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('design_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('designer_id')->constrained()->cascadeOnDelete();
            $table->string('file_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size');
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->timestamps();
            $table->index(['design_request_id', 'version']);
            $table->index('designer_id');
        });

        Schema::create('design_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('design_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->text('feedback');
            $table->string('status')->default('open')->index();
            $table->timestamps();
            $table->index(['design_request_id', 'status']);
            $table->index('requested_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_revisions');
        Schema::dropIfExists('design_deliverables');
        Schema::dropIfExists('design_quotations');
        Schema::dropIfExists('design_attachments');
        Schema::dropIfExists('design_requests');
        Schema::dropIfExists('designers');
        Schema::dropIfExists('design_services');
    }
};
