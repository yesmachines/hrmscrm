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
     
        Schema::table('benefit_requests', function (Blueprint $table) {
            //
            $table->decimal('net_amount', 15, 2)->after('currency')->default(0.00);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('benefit_requests', function (Blueprint $table) {
            //
        });
    }
};
