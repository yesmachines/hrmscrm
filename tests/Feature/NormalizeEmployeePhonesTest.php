<?php

use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Support\UaeMobileNumber;
use Illuminate\Support\Str;

function employeeWithPhone(?string $phone): Employee
{
    return Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create()->id,
        'emp_num' => 'PH-'.Str::upper(Str::random(6)),
        'designation' => 'Employee',
        'division' => 'Operations',
        'phone' => $phone,
        'status' => 1,
    ]);
}

test('UAE mobile numbers are normalised from common formats', function (string $input) {
    expect(UaeMobileNumber::normalize($input))->toBe('+971542791582');
})->with([
    '0542791582',
    '542791582',
    '+971542791582',
    '971542791582',
    '00971 54-279-1582',
    '+971 (0) 54 279 1582',
]);

test('non-UAE-mobile numbers are rejected', function (?string $input) {
    expect(UaeMobileNumber::normalize($input))->toBeNull();
})->with([
    'landline' => '042345678',
    'too short' => '5427915',
    'foreign prefix' => '+44542791582',
    'blank' => '',
    'null' => null,
]);

test('dry run reports changes without saving them', function () {
    $employee = employeeWithPhone('0542791582');

    $this->artisan('employees:normalize-phones')
        ->expectsOutputToContain('Dry run only')
        ->assertSuccessful();

    expect($employee->fresh()->phone)->toBe('0542791582');
});

test('force saves valid numbers and skips invalid and duplicate numbers', function () {
    $valid = employeeWithPhone('507438990');
    $alreadyNormalised = employeeWithPhone('+971565442675');
    $invalid = employeeWithPhone('042345678');
    $duplicateA = employeeWithPhone('0549945327');
    $duplicateB = employeeWithPhone('+971 54 994 5327');

    $this->artisan('employees:normalize-phones', ['--force' => true])
        ->expectsOutputToContain('Invalid and duplicate numbers are skipped')
        ->assertSuccessful();

    expect($valid->fresh()->phone)->toBe('+971507438990')
        ->and($alreadyNormalised->fresh()->phone)->toBe('+971565442675')
        ->and($invalid->fresh()->phone)->toBe('042345678')
        ->and($duplicateA->fresh()->phone)->toBe('0549945327')
        ->and($duplicateB->fresh()->phone)->toBe('+971 54 994 5327');
});
