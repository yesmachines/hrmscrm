<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('employee_documents') && ! Schema::hasColumn('employee_documents', 'deleted_at')) {
            Schema::table('employee_documents', function (Blueprint $table): void {
                $table->softDeletes();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('employee_documents') && Schema::hasColumn('employee_documents', 'deleted_at')) {
            Schema::table('employee_documents', function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
};
