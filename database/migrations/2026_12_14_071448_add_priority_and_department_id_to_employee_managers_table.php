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
        $schema = Schema::connection('salescrm');

        if (! $schema->hasTable('employee_managers')) {
            return;
        }

        if (! $schema->hasColumn('employee_managers', 'department_id')) {
            $schema->table('employee_managers', function (Blueprint $table): void {
                $table->unsignedBigInteger('department_id')->nullable()->after('manager_id');
                $table->index('department_id');
            });
        }

        if (! $schema->hasColumn('employee_managers', 'priority')) {
            $schema->table('employee_managers', function (Blueprint $table): void {
                $table->integer('priority')->nullable()->default(1)->after('department_id');
            });
        }
    }

    /**
     * Intentionally empty because these columns are also managed by earlier migrations.
     */
    public function down(): void {}
};
