<?php

use App\Models\EmployeeProfile;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Support\SalesCrmRoles;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function createProfileApiEmployee(string $role = 'employee'): array
{
    $user = SalesCrmUser::query()->create([
        'name' => 'Profile User '.Str::random(4),
        'email' => 'profile.'.Str::lower(Str::random(8)).'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);

    if ($role !== 'employee') {
        SalesCrmRoles::assignRoles($user->id, [$role]);
    }

    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'PRF-'.Str::upper(Str::random(6)),
        'phone' => '+97150'.random_int(1000000, 9999999),
        'designation' => 'Engineer',
        'division' => 'Engineering',
        'status' => 1,
    ]);

    return [$user, $employee];
}

test('authenticated employee can update own profile via PATCH /api/v1/me', function () {
    [$user, $employee] = createProfileApiEmployee();
    Sanctum::actingAs($user);

    $response = $this->patchJson(route('api.v1.me.update'), [
        'name' => 'Updated Employee Name',
        'personal_email' => 'personal@example.com',
        'personal_mobile' => '+971501234567',
        'address_uae' => 'Dubai Silicon Oasis',
        'marital_status' => 'married',
        'blood_group' => 'O+',
    ]);

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.name', 'Updated Employee Name')
        ->assertJsonPath('data.employee.profile.personal_email', 'personal@example.com')
        ->assertJsonPath('data.employee.profile.personal_mobile', '+971501234567')
        ->assertJsonPath('data.employee.profile.address_uae', 'Dubai Silicon Oasis')
        ->assertJsonPath('data.employee.profile.marital_status', 'married')
        ->assertJsonPath('data.employee.profile.blood_group', 'O+');

    $profile = EmployeeProfile::query()->where('employee_id', $employee->id)->first();
    expect($profile)->not->toBeNull()
        ->and($profile->personal_email)->toBe('personal@example.com')
        ->and($user->fresh()->name)->toBe('Updated Employee Name');
});

test('hr can update any employee profile via PATCH /api/v1/hr/employees/{id}', function () {
    [$hrUser] = createProfileApiEmployee('hr');
    [$targetUser, $targetEmployee] = createProfileApiEmployee();
    Sanctum::actingAs($hrUser);

    $this->patchJson(route('api.v1.hr.employees.update', $targetEmployee->id), [
        'name' => 'HR Updated Name',
        'address_home' => 'Kochi, Kerala',
        'emergency_contact_name' => 'Jane Doe',
        'emergency_mobile' => '+971559876543',
    ])
        ->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.employee.name', 'HR Updated Name')
        ->assertJsonPath('data.employee.profile.emergency_contact_name', 'Jane Doe')
        ->assertJsonPath('data.employee.profile.emergency_mobile', '+971559876543');

    expect($targetUser->fresh()->name)->toBe('HR Updated Name')
        ->and(EmployeeProfile::query()->where('employee_id', $targetEmployee->id)->value('address_home'))->toBe('Kochi, Kerala');
});

test('non-hr employee cannot update another employee via hr endpoint', function () {
    [$employeeUser] = createProfileApiEmployee();
    [, $otherEmployee] = createProfileApiEmployee();
    Sanctum::actingAs($employeeUser);

    $this->patchJson(route('api.v1.hr.employees.update', $otherEmployee->id), [
        'address_uae' => 'Unauthorized',
    ])->assertForbidden();
});
