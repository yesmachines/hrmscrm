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
        // Existing audit rows are intentionally discarded when switching to private batch files.
        Schema::dropIfExists('employee_import_logs');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('employee_import_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch_id')->index();
            $table->unsignedBigInteger('employee_id')->index();
            $table->string('emp_num')->index();
            $table->string('employee_name')->nullable();
            $table->string('action', 20);
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('actor_name')->nullable();
            $table->json('changes');
            $table->timestamps();
        });
    }
};
