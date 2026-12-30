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
        Schema::create('deductions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('deduction_type_id');
            $table->unsignedBigInteger('employee_id');  
            $table->string('deduction_no', 100)->unique()->index();
            $table->decimal('total_amount', 15, 2)->default(0.00);
            $table->string('currency', 3);
            $table->enum('paid_back', ['installment', 'one_time']);
            $table->date('deduction_start')->nullable();
            $table->integer('through_months')->nullable();
            $table->decimal('installment_amount', 15, 2)->default(0.00)->nullable();
            $table->unsignedBigInteger('created_by');            
            $table->text('remark')->nullable();
            $table->enum('status', ['pending', 'active', 'completed', 'cancelled'])->default('pending');            
            $table->timestamps();


        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deductions');
    }
};
