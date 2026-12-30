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
        Schema::create('deduction_recoveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('deduction_id');
            $table->enum('recovery_source', ['salary', 'reward', 'benefits']);
            $table->unsignedBigInteger('source_id');
            $table->decimal('recovered_amount', 15, 2)->default(0.00);
            $table->string('currency', 3);
            $table->date('recovered_on');
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('processed_by'); 
            $table->timestamps();	
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deduction_recoveries');
    }
};
