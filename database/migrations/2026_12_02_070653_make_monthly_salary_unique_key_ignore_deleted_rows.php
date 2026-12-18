<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Allows re-adding a salary for the same employee and month after soft-deletion.
     * `live_key` is 1 when not deleted and NULL when soft-deleted (unrelated to Draft/Active status),
     * so MySQL allows only one non-deleted row per employee/month while ignoring deleted rows.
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
