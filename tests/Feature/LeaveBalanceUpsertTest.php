<?php

use App\Models\LeaveBalance;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    // Stale role assignments linger from earlier test runs (model_has_roles is never
    // cleared elsewhere); clear them so a freshly-created user id can't inherit a role
    // it was never assigned in this test.
    DB::connection('salescrm')->table('model_has_roles')->delete();

    $this->admin = createHrmsLoginUser('admin');

    $this->organisation = Organisation::query()->create([
        'org_name' => 'Acme Corp',
        'short_name' => 'ACME',
        'status' => 1,
    ]);

    $this->leaveType = LeaveType::query()->create([
        'leave_name' => 'Compensatory Leave',
        'code' => 'COMPENSATORY',
        'is_paid' => true,
        'requires_approval' => true,
        'status' => 1,
    ]);

    LeavePolicy::query()->create([
        'leave_type_id' => $this->leaveType->id,
        'organisation_id' => $this->organisation->id,
        'carry_forward_weeks' => 12,
        'allow_balance' => true,
    ]);

    $user = SalesCrmUser::factory()->create();
    $this->employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'EMP-BAL-'.uniqid(),
        'organisation_id' => $this->organisation->id,
        'designation' => 'Engineer',
        'division' => 'Technology',
        'status' => 1,
        'has_report' => false,
    ]);
});

test('lookup returns null when no balance exists yet for the employee, leave type and year', function () {
    $this->actingAs($this->admin)
        ->getJson(route('leave-balances.lookup', [
            'employee_id' => $this->employee->id,
            'leave_type_id' => $this->leaveType->id,
            'year' => now()->year,
        ]))
        ->assertOk()
        ->assertJsonPath('balance', null);
});

test('lookup returns the existing balance so the form can show current values', function () {
    $balance = LeaveBalance::query()->create([
        'employee_id' => $this->employee->id,
        'leave_type_id' => $this->leaveType->id,
        'year' => now()->year,
        'allocated' => 4,
        'balance' => 4,
    ]);

    $this->actingAs($this->admin)
        ->getJson(route('leave-balances.lookup', [
            'employee_id' => $this->employee->id,
            'leave_type_id' => $this->leaveType->id,
            'year' => now()->year,
        ]))
        ->assertOk()
        ->assertJsonPath('balance.id', $balance->id)
        ->assertJsonPath('balance.allocated', 4);
});

test('adding a balance for an employee, leave type and year that already has one updates it instead of creating a duplicate', function () {
    $balance = LeaveBalance::query()->create([
        'employee_id' => $this->employee->id,
        'leave_type_id' => $this->leaveType->id,
        'year' => now()->year,
        'allocated' => 2,
        'balance' => 2,
    ]);

    $this->actingAs($this->admin)
        ->post(route('leave-balances.store'), [
            'employee_id' => $this->employee->id,
            'leave_type_id' => $this->leaveType->id,
            'year' => now()->year,
            'allocated' => 6,
            'carried_forward' => 0,
            'used' => 0,
            'pending' => 0,
            'encashed' => 0,
            'earned' => 0,
            'balance' => 6,
        ])
        ->assertRedirect(route('leave-balances.index'));

    expect(LeaveBalance::query()
        ->where('employee_id', $this->employee->id)
        ->where('leave_type_id', $this->leaveType->id)
        ->where('year', now()->year)
        ->count())->toBe(1);

    expect($balance->refresh()->allocated)->toBe(6.0)
        ->and($balance->balance)->toBe(6.0)
        ->and($balance->leave_validity)->not->toBeNull()
        ->and($balance->leave_validity->isSameDay(now()->addWeeks(12)))->toBeTrue();
});

test('adding a balance for a new employee, leave type and year combination still creates a row', function () {
    $this->actingAs($this->admin)
        ->post(route('leave-balances.store'), [
            'employee_id' => $this->employee->id,
            'leave_type_id' => $this->leaveType->id,
            'year' => now()->year,
            'allocated' => 3,
            'carried_forward' => 0,
            'used' => 0,
            'pending' => 0,
            'encashed' => 0,
            'earned' => 0,
            'balance' => 3,
        ])
        ->assertRedirect(route('leave-balances.index'));

    $balance = LeaveBalance::query()
        ->where('employee_id', $this->employee->id)
        ->where('leave_type_id', $this->leaveType->id)
        ->where('year', now()->year)
        ->firstOrFail();

    expect($balance->allocated)->toBe(3.0)
        ->and($balance->leave_validity)->not->toBeNull();
});
