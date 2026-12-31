<?php

use App\Models\EmployeeProfile;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

test('dry run previews password resets without modifying passwords', function () {
    $user = SalesCrmUser::factory()->create([
        'password' => Hash::make('original-secret'),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'RP-'.Str::upper(Str::random(8)),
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
        ->expectsOutputToContain('Dry run only. No passwords were changed.')
        ->assertSuccessful();

    expect(Hash::check('original-secret', $user->fresh()->password))->toBeTrue();

    $employee->delete();
    $user->delete();
});

test('force resets passwords using dob_passport, dob_personal, joining_date, then created_at fallback order', function () {
    $passportUser = SalesCrmUser::factory()->create(['password' => Hash::make('old-1')]);
    $passportEmp = Employee::query()->create([
        'user_id' => $passportUser->id,
        'emp_num' => 'RP-'.Str::upper(Str::random(8)),
        'phone' => '+971 50 123 4567',
        'designation' => 'Engineer',
        'division' => 'Sales',
        'joining_date' => '2020-01-01',
        'status' => 1,
    ]);
    EmployeeProfile::factory()->create([
        'employee_id' => $passportEmp->id,
        'dob_passport' => '1988-11-03',
        'dob_personal' => '1989-01-01',
    ]);

    $personalUser = SalesCrmUser::factory()->create(['password' => Hash::make('old-2')]);
    $personalEmp = Employee::query()->create([
        'user_id' => $personalUser->id,
        'emp_num' => 'RP-'.Str::upper(Str::random(8)),
        'phone' => '+971559876543',
        'designation' => 'Analyst',
        'division' => 'Ops',
        'joining_date' => '2021-03-10',
        'status' => 1,
    ]);
    EmployeeProfile::factory()->create([
        'employee_id' => $personalEmp->id,
        'dob_passport' => null,
        'dob_personal' => '1994-06-15',
    ]);

    $joiningUser = SalesCrmUser::factory()->create(['password' => Hash::make('old-3')]);
    $joiningEmp = Employee::query()->create([
        'user_id' => $joiningUser->id,
        'emp_num' => 'RP-'.Str::upper(Str::random(8)),
        'phone' => '+971551112222',
        'designation' => 'Support',
        'division' => 'Ops',
        'joining_date' => '2022-08-01',
        'status' => 1,
    ]);
    EmployeeProfile::factory()->create([
        'employee_id' => $joiningEmp->id,
        'dob_passport' => null,
        'dob_personal' => null,
    ]);

    $createdUser = SalesCrmUser::factory()->create(['password' => Hash::make('old-4')]);
    $createdEmp = Employee::query()->create([
        'user_id' => $createdUser->id,
        'emp_num' => 'RP-'.Str::upper(Str::random(8)),
        'phone' => '+971553334444',
        'designation' => 'Coordinator',
        'division' => 'Ops',
        'joining_date' => null,
        'status' => 0,
    ]);
    Employee::query()->whereKey($createdEmp->id)->update(['created_at' => '2023-04-12 10:00:00']);

    $shortPhoneUser = SalesCrmUser::factory()->create(['password' => Hash::make('keep-me')]);
    $shortPhoneEmp = Employee::query()->create([
        'user_id' => $shortPhoneUser->id,
        'emp_num' => 'RP-'.Str::upper(Str::random(8)),
        'phone' => '123',
        'designation' => 'Intern',
        'division' => 'Ops',
        'status' => 1,
    ]);
    EmployeeProfile::factory()->create([
        'employee_id' => $shortPhoneEmp->id,
        'dob_passport' => '1999-07-10',
    ]);

    $this->artisan('employees:reset-passwords --force --active --all')
        ->expectsOutputToContain('Updated passwords for ')
        ->assertSuccessful();

    expect(Hash::check('123456@19884567', $passportUser->fresh()->password))->toBeTrue()
        ->and(Hash::check('123456@19946543', $personalUser->fresh()->password))->toBeTrue()
        ->and(Hash::check('123456@20222222', $joiningUser->fresh()->password))->toBeTrue()
        ->and(Hash::check('old-4', $createdUser->fresh()->password))->toBeTrue()
        ->and(Hash::check('keep-me', $shortPhoneUser->fresh()->password))->toBeTrue();

    $this->artisan('employees:reset-passwords --force --all')
        ->expectsOutputToContain('Updated passwords for ')
        ->assertSuccessful();

    expect(Hash::check('123456@20234444', $createdUser->fresh()->password))->toBeTrue();

    foreach ([$passportEmp, $personalEmp, $joiningEmp, $createdEmp, $shortPhoneEmp] as $emp) {
        $emp->delete();
    }
    foreach ([$passportUser, $personalUser, $joiningUser, $createdUser, $shortPhoneUser] as $usr) {
        $usr->delete();
    }
});

test('default run without --all only resets target employee numbers', function () {
    $targetUser = SalesCrmUser::factory()->create(['password' => Hash::make('old-target')]);
    $targetEmp = Employee::query()->create([
        'user_id' => $targetUser->id,
        'emp_num' => 'Y1124-80',
        'phone' => '+971501112222',
        'designation' => 'BDA',
        'division' => 'Buds',
        'joining_date' => '2026-12-17',
        'status' => 1,
    ]);

    $otherUser = SalesCrmUser::factory()->create(['password' => Hash::make('old-other')]);
    $otherEmp = Employee::query()->create([
        'user_id' => $otherUser->id,
        'emp_num' => 'RP-'.Str::upper(Str::random(8)),
        'phone' => '+971503334444',
        'designation' => 'Dev',
        'division' => 'Tech',
        'joining_date' => '2026-01-01',
        'status' => 1,
    ]);

    $this->artisan('employees:reset-passwords --force')
        ->assertSuccessful();

    expect(Hash::check('123456@20262222', $targetUser->fresh()->password))->toBeTrue()
        ->and(Hash::check('old-other', $otherUser->fresh()->password))->toBeTrue();

    $targetEmp->delete();
    $otherEmp->delete();
    $targetUser->delete();
    $otherUser->delete();
});
