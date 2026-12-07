<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

test('the repair migration restores missing priority and department_id columns', function () {
    $schema = Schema::connection('salescrm');

    if ($schema->hasColumn('employee_managers', 'department_id')) {
        $schema->table('employee_managers', function (Blueprint $table): void {
            $table->dropColumn('department_id');
        });
    }

    if ($schema->hasColumn('employee_managers', 'priority')) {
        $schema->table('employee_managers', function (Blueprint $table): void {
            $table->dropColumn('priority');
        });
    }

    expect($schema->hasColumn('employee_managers', 'priority'))->toBeFalse()
        ->and($schema->hasColumn('employee_managers', 'department_id'))->toBeFalse();

    $migration = require database_path('migrations/2026_12_07_133034_ensure_priority_and_department_id_on_employee_managers_table.php');
    $migration->up();
    $migration->up();

    expect($schema->hasColumn('employee_managers', 'priority'))->toBeTrue()
        ->and($schema->hasColumn('employee_managers', 'department_id'))->toBeTrue();
});
