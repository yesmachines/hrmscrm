<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
         //Migrate existing rows off the old/removed value first
        DB::table('reward_approval_statuses')
            ->where('status', 'paid') 
            ->update(['status' => 'approved']); // Set to a valid value

        Schema::table('reward_approval_statuses', function (Blueprint $table) {
            //            
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->change();
            $table->decimal('amount', 15, 2)->after('comments')->default(0.00);
            $table->string('currency', 3)->after('amount');
            $table->enum('payment_status', ['not_applicable', 'OTP', 'OTPAD', 'paid'])
            ->default('not_applicable')->after('status'); 

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reward_approval_statuses', function (Blueprint $table) {
            //
        });
    }
};
