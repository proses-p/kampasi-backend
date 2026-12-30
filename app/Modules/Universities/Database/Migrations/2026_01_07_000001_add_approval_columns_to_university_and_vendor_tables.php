<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['universities', 'programmes', 'courses'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('status')->default('approved')->index();
                $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        Schema::table('vendors', function (Blueprint $table): void {
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table): void {
            $table->dropForeign(['submitted_by']);
            $table->dropColumn('submitted_by');
        });

        foreach (['courses', 'programmes', 'universities'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropForeign(['submitted_by']);
                $table->dropIndex(['status']);
                $table->dropColumn(['status', 'submitted_by']);
            });
        }
    }
};
