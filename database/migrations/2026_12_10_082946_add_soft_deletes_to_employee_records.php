<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employee_profiles') && ! Schema::hasColumn('employee_profiles', 'deleted_at')) {
            Schema::table('employee_profiles', function (Blueprint $table): void {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('employee_profiles') && Schema::hasColumn('employee_profiles', 'deleted_at')) {
            Schema::table('employee_profiles', function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
};
