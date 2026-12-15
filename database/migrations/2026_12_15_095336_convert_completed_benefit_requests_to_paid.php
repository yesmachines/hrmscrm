<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('benefit_requests')->where('status', 'completed')->update(['status' => 'paid']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('benefit_requests')->where('status', 'paid')->update(['status' => 'completed']);
    }
};
