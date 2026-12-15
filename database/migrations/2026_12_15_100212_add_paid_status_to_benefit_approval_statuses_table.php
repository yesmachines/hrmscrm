<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('benefit_approval_statuses', function (Blueprint $table) {
            $table->enum('status', ['submitted', 'approved', 'rejected', 'expired', 'paid'])->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('benefit_approval_statuses')->where('status', 'paid')->exists()) {
            throw new RuntimeException('Cannot remove paid status while payment history exists.');
        }

        Schema::table('benefit_approval_statuses', function (Blueprint $table) {
            $table->enum('status', ['submitted', 'approved', 'rejected', 'expired'])->change();
        });
    }
};
