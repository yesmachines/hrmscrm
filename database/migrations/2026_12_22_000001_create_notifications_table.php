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
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->unsignedBigInteger('employee_id')->nullable()->index();
            $table->string('recipient_type', 32)->default('employee')->index();
            $table->string('module', 64)->nullable()->index();
            $table->text('data');
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();

            $table->index(
                ['notifiable_type', 'notifiable_id', 'recipient_type', 'read_at'],
                'notifications_notifiable_recipient_read_idx',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
