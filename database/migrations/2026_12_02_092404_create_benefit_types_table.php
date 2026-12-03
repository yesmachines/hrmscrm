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
        Schema::create('benefit_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->string('name');
            $table->string('code')->unique();
            $table->enum('applies_to', ['employee', 'dependent']);
            $table->unsignedTinyInteger('claim_count');
            $table->unsignedInteger('minimum_service_year');
            $table->enum('marital_status', ['married', 'unmarried', 'any']);
            $table->json('allowed_relationships');
            $table->unsignedTinyInteger('status')->default(1);
            $table->json('allowed_documents');
            $table->string('claim_form_file')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('benefit_types');
    }
};
