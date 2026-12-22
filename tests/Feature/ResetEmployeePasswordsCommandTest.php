<?php

use App\Models\EmployeeProfile;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use Illuminate\Support\Facades\Hash;

test('dry run previews password resets without modifying user passwords', function () {
    $user = SalesCrmUser::factory()->create([
        'password' => Hash::make('original-secret'),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'Y0124-01',
        'phone' => '+971566886721',
        'designation' => 'Developer',
        'division' => 'Tech',
        'status' => 1,
    ]);

    EmployeeProfile::factory()->create([
        'employee_id' => $employee->id,
        'dob_passport' => '1992-05-14',
    ]);

    $this->artisan('employees:reset-passwords')
        ->expectsOutputToContain('123456@19926721')
        ->expectsOutputToContain('Dry run only. No passwords were changed.')
        ->assertSuccessful();

    expect(Hash::check('original-secret', $user->fresh()->password))->toBeTrue();
});

test('force resets passwords to 123456@ plus passport dob year and last 4 phone digits', function () {
    $readyUser = SalesCrmUser::factory()->create([
        'password' => Hash::make('old-password-1'),
    ]);
    $readyEmployee = Employee::query()->create([
        'user_id' => $readyUser->id,
        'emp_num' => 'Y0124-02',
        'phone' => '+971 50 123 4567',
        'designation' => 'Engineer',
        'division' => 'Sales',
        'status' => 1,
    ]);
    EmployeeProfile::factory()->create([
        'employee_id' => $readyEmployee->id,
        'dob_passport' => '1988-11-03',
    ]);

    $inactiveUser = SalesCrmUser::factory()->create([
        'password' => Hash::make('old-password-2'),
    ]);
    $inactiveEmployee = Employee::query()->create([
        'user_id' => $inactiveUser->id,
        'emp_num' => 'Y0124-03',
        'phone' => '+971559876543',
        'designation' => 'Analyst',
        'division' => 'Ops',
        'status' => 0,
    ]);
    EmployeeProfile::factory()->create([
        'employee_id' => $inactiveEmployee->id,
        'dob_passport' => '1995-02-20',
    ]);

    $noDobUser = SalesCrmUser::factory()->create([
        'password' => Hash::make('keep-me-1'),
    ]);
    $noDobEmployee = Employee::query()->create([
        'user_id' => $noDobUser->id,
        'emp_num' => 'Y0124-04',
        'phone' => '+971551112222',
        'designation' => 'Support',
        'division' => 'Ops',
        'status' => 1,
    ]);
    EmployeeProfile::factory()->create([
        'employee_id' => $noDobEmployee->id,
        'dob_passport' => null,
    ]);

    $shortPhoneUser = SalesCrmUser::factory()->create([
        'password' => Hash::make('keep-me-2'),
    ]);
    $shortPhoneEmployee = Employee::query()->create([
        'user_id' => $shortPhoneUser->id,
        'emp_num' => 'Y0124-05',
        'phone' => '123',
        'designation' => 'Intern',
        'division' => 'Ops',
        'status' => 1,
    ]);
    EmployeeProfile::factory()->create([
        'employee_id' => $shortPhoneEmployee->id,
        'dob_passport' => '1999-07-10',
    ]);

    $this->artisan('employees:reset-passwords --force --active')
        ->expectsOutputToContain('Updated passwords for 1 user(s).')
        ->assertSuccessful();

    expect(Hash::check('123456@19884567', $readyUser->fresh()->password))->toBeTrue()
        ->and(Hash::check('old-password-2', $inactiveUser->fresh()->password))->toBeTrue()
        ->and(Hash::check('keep-me-1', $noDobUser->fresh()->password))->toBeTrue()
        ->and(Hash::check('keep-me-2', $shortPhoneUser->fresh()->password))->toBeTrue();

    $this->artisan('employees:reset-passwords --force')
        ->expectsOutputToContain('Updated passwords for 2 user(s).')
        ->assertSuccessful();

    expect(Hash::check('123456@19956543', $inactiveUser->fresh()->password))->toBeTrue();
});
