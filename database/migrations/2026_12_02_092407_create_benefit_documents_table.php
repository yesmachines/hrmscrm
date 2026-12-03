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
        Schema::create('benefit_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benefit_request_id')->constrained('benefit_requests')->cascadeOnDelete();
            $table->string('document_name');
            $table->string('document_file');
            $table->enum('status', ['submitted', 'approved', 'rejected', 'expired']);
            $table->date('expiry_date')->nullable();
            $table->index(['status', 'expiry_date'], 'benefit_documents_status_expiry_idx');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('benefit_documents');
    }
};
