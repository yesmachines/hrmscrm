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
        DB::table('rewards')
            ->where('status', 'paid') 
            ->update(['status' => 'approved']); // Set to a valid value

        Schema::table('rewards', function (Blueprint $table) {

            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->change();
            $table->enum('payment_status', ['not_applicable', 'OTP', 'OTPAD', 'paid'])
            ->default('not_applicable')->after('status'); ;
            $table->decimal('approval_amount', 15, 2)->after('currency')->default(0.00);
            $table->decimal('total_deduction', 15, 2)->after('currency')->default(0.00);
            $table->decimal('total_paid', 15, 2)->after('currency')->default(0.00);
            $table->decimal('remaining_payable', 15, 2)->after('currency')->default(0.00);

        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            //
        });
    }
};
