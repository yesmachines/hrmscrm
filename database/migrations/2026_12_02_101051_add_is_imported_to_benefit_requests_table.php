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
        Schema::table('benefit_requests', function (Blueprint $table) {
            $table->boolean('is_imported')->default(false);
            $table->unsignedBigInteger('imported_by')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('benefit_requests', function (Blueprint $table) {
            $table->dropColumn(['imported_by', 'is_imported']);
        });
    }
};
