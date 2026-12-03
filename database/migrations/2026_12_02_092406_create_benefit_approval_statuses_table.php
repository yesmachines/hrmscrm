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
        Schema::create('benefit_approval_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benefit_request_id')->constrained('benefit_requests')->cascadeOnDelete();
            $table->unsignedBigInteger('done_by');
            $table->dateTime('done_on');
            $table->text('comments')->nullable();
            $table->enum('status', ['submitted', 'approved', 'rejected', 'expired']);
            $table->index('done_by');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('benefit_approval_statuses');
    }
};
