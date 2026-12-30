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
        Schema::table('benefit_approval_statuses', function (Blueprint $table) {
            //
            $table->decimal('amount', 15, 2)->after('comments')->default(0.00);
            $table->string('currency', 3)->after('amount');            
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('benefit_approval_statuses', function (Blueprint $table) {
            //
        });
    }
};
