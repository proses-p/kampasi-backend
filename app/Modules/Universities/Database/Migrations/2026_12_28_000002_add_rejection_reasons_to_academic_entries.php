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
                $table->text('rejection_reason')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['courses', 'programmes', 'universities'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('rejection_reason');
            });
        }
    }
};
