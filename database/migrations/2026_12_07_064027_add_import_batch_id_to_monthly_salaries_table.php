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
        Schema::table('monthly_salaries', function (Blueprint $table) {
            Schema::table('monthly_salaries', function (Blueprint $table): void {
                $table->uuid('import_batch_id')->nullable()->index();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monthly_salaries', function (Blueprint $table) {
            Schema::table('monthly_salaries', function (Blueprint $table): void {
                $table->dropIndex(['import_batch_id']);
                $table->dropColumn('import_batch_id');
            });
        });
    }
};
