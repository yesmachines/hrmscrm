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
        Schema::create('benefit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benefit_type_id')->constrained('benefit_types')->restrictOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->string('request_no')->unique();
            $table->date('request_date');
            $table->text('remarks');
            $table->enum('status', ['draft', 'submitted', 'approved', 'rejected', 'completed', 'cancelled']);
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('currency', 10)->nullable();
            $table->string('relationship')->nullable();
            $table->index(['employee_id', 'benefit_type_id', 'request_date'], 'benefit_requests_employee_type_date_idx');
            $table->index(['employee_id', 'status', 'request_date'], 'benefit_requests_employee_status_date_idx');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('benefit_requests');
    }
};
