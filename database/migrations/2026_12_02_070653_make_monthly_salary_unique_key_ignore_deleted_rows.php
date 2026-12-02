<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * live_key is 1 for live rows and NULL for soft-deleted rows. MySQL treats NULLs as
     * distinct in unique indexes, so any number of deleted rows may share an employee and
     * month while only one live row is allowed.
     */
    public function up(): void
    {
        Schema::table('monthly_salaries', function (Blueprint $table) {
            $table->unsignedTinyInteger('live_key')->nullable()->virtualAs('CASE WHEN deleted_at IS NULL THEN 1 ELSE NULL END');
        });

        Schema::table('monthly_salaries', function (Blueprint $table) {
            $table->unique(['employee_id', 'salary_month', 'live_key'], 'monthly_salaries_employee_month_live_unique');
            $table->dropUnique(['employee_id', 'salary_month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monthly_salaries', function (Blueprint $table) {
            $table->unique(['employee_id', 'salary_month']);
            $table->dropUnique('monthly_salaries_employee_month_live_unique');
        });

        Schema::table('monthly_salaries', function (Blueprint $table) {
            $table->dropColumn('live_key');
        });
    }
};
