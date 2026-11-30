<?php

use App\Models\LeaveBalance;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use App\Services\LeaveRequestBalanceService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

beforeEach(function () {
    $organisation = Organisation::query()->create([
        'org_name' => 'Balance Test Organisation',
        'short_name' => fake()->unique()->bothify('BAL-#####'),
        'status' => 1,
    ]);
    $this->employeeUser = User::factory()->create();
    $this->employee = Employee::query()->create([
        'user_id' => $this->employeeUser->id,
        'emp_num' => fake()->unique()->bothify('BAL-#####'),
        'organisation_id' => $organisation->id,
        'designation' => 'Engineer',
        'division' => 'Technology',
        'status' => 1,
        'has_report' => false,
    ]);
    $this->type = LeaveType::query()->create([
        'leave_name' => 'Balance Test Leave',
        'code' => fake()->unique()->bothify('BAL-#####'),
        'requires_approval' => true,
        'status' => 1,
    ]);
    $this->policy = LeavePolicy::query()->create([
        'leave_type_id' => $this->type->id,
        'organisation_id' => $organisation->id,
        'allow_balance' => true,
    ]);
    $this->data = [
        'employee_id' => $this->employee->id,
        'leave_type_id' => $this->type->id,
        'start_date' => '2027-04-05',
        'end_date' => '2027-04-06',
        'request_type' => 'fullday',
        'status' => 'applied',
    ];
});

function submitBalanceTestLeave(TestCase $test, string $flow, array $data): TestResponse
{
    Auth::forgetGuards();
    if ($flow === 'employee api') {
        return $test->withToken($test->employeeUser->createToken('balance-test')->plainTextToken)
            ->postJson(route('api.v1.leaves.store'), $data);
    }

    $actor = createHrmsLoginUser($flow === 'admin web' ? 'admin' : 'hr');
    if ($flow === 'hr api') {
        return $test->withToken($actor->createToken('balance-test')->plainTextToken)
            ->postJson(route('api.v1.hr.leaves.apply'), $data);
    }

    return $test->actingAs($actor)->post(route('leave-requests.store'), $data);
}

test('all submission paths reject missing insufficient expired and already reserved balances', function (string $flow) {
    $reject = function (string $field) use ($flow): void {
        $response = submitBalanceTestLeave($this, $flow, $this->data);
        if (str_ends_with($flow, 'api')) {
            $response->assertUnprocessable()->assertJsonValidationErrors($field);
        } else {
            $response->assertRedirect()->assertSessionHasErrors($field);
        }
    };

    $reject('leave_type_id');
    $balance = LeaveBalance::query()->create([
        'employee_id' => $this->employee->id,
        'leave_type_id' => $this->type->id,
        'year' => 2026,
        'allocated' => 2,
        'balance' => 2,
    ]);
    $reject('leave_type_id');
    $balance->update(['year' => 2027, 'balance' => 0]);
    $reject('total_days');
    $balance->update(['balance' => 1.5]);
    $reject('total_days');
    $balance->update(['balance' => 2, 'leave_validity' => now()->subDay()]);
    $reject('leave_type_id');
    $balance->update(['leave_validity' => null]);

    $other = LeaveRequest::query()->create([
        ...$this->data,
        'start_date' => '2027-04-07',
        'end_date' => '2027-04-07',
        'request_type' => 'firsthalf',
        'total_days' => 0.5,
    ]);
    $reject('total_days');
    expect(LeaveRequest::query()->where('employee_id', $this->employee->id)->count())->toBe(1);

    $balance->update(['allocated' => 2.5, 'balance' => 2.5]);
    $response = submitBalanceTestLeave($this, $flow, $this->data);
    if (str_ends_with($flow, 'api')) {
        $response->assertCreated();
    } else {
        $response->assertRedirect()->assertSessionHasNoErrors();
    }
    expect($balance->refresh()->pending)->toBe(2.5)
        ->and($balance->balance)->toBe(2.5)
        ->and($balance->used)->toBe(0.0)
        ->and($other->refresh()->status)->toBe('applied');
})->with(['employee api', 'hr api', 'hr web', 'admin web']);

test('employee edits and approvals reuse their own pending days without overbooking another request', function () {
    $balance = LeaveBalance::query()->create([
        'employee_id' => $this->employee->id,
        'leave_type_id' => $this->type->id,
        'year' => 2027,
        'allocated' => 2.5,
        'balance' => 2.5,
    ]);
    $id = submitBalanceTestLeave($this, 'employee api', $this->data)->assertCreated()->json('data.id');
    submitBalanceTestLeave($this, 'employee api', [
        ...$this->data,
        'start_date' => '2027-04-09',
        'end_date' => '2027-04-09',
        'request_type' => 'firsthalf',
    ])->assertCreated();

    $this->putJson(route('api.v1.leaves.update', $id), [
        'start_date' => '2027-04-05', 'end_date' => '2027-04-08',
    ])->assertUnprocessable()->assertJsonValidationErrors('total_days');
    expect($balance->refresh()->pending)->toBe(2.5);
    $this->putJson(route('api.v1.leaves.update', $id), [
        'start_date' => '2027-04-05', 'end_date' => '2027-04-05',
        'request_type' => 'firsthalf',
    ])->assertOk();
    expect($balance->refresh()->pending)->toBe(1.0);
    $this->putJson(route('api.v1.leaves.update', $id), [
        'start_date' => '2027-04-05', 'end_date' => '2027-04-06',
        'request_type' => 'fullday',
    ])->assertOk();
    expect($balance->refresh()->pending)->toBe(2.5);

    Auth::forgetGuards();
    $hr = createHrmsLoginUser('hr');
    $this->withToken($hr->createToken('balance-test')->plainTextToken)
        ->postJson(route('api.v1.hr.leaves.approve', $id))->assertOk();
    expect($balance->refresh()->pending)->toBe(0.5)
        ->and($balance->used)->toBe(2.0)
        ->and($balance->balance)->toBe(0.5);
});

test('approved admin edits refund and deduct through the shared balance service', function () {
    $balance = LeaveBalance::query()->create([
        'employee_id' => $this->employee->id, 'leave_type_id' => $this->type->id,
        'year' => 2027, 'allocated' => 2, 'balance' => 2,
    ]);
    submitBalanceTestLeave($this, 'hr web', [...$this->data, 'status' => 'approved'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $leave = LeaveRequest::query()->where('employee_id', $this->employee->id)->firstOrFail();
    expect($balance->refresh()->balance)->toBe(0.0)->and($balance->used)->toBe(2.0);

    $this->put(route('leave-requests.update', $leave), [
        ...$this->data, 'status' => 'approved',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($balance->refresh()->balance)->toBe(0.0)->and($balance->used)->toBe(2.0);

    $this->put(route('leave-requests.update', $leave), [
        ...$this->data, 'status' => 'approved', 'end_date' => '2027-04-08',
    ])->assertRedirect()->assertSessionHasErrors('total_days');
    expect($balance->refresh()->balance)->toBe(0.0)->and($balance->used)->toBe(2.0);

    $this->put(route('leave-requests.update', $leave), [
        ...$this->data, 'status' => 'approved',
        'end_date' => '2027-04-05', 'request_type' => 'firsthalf',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($balance->refresh()->balance)->toBe(1.5)->and($balance->used)->toBe(0.5);
    $this->post(route('leave-requests.cancel', $leave))->assertRedirect()->assertSessionHasNoErrors();
    expect($balance->refresh()->balance)->toBe(2.0)
        ->and($balance->used)->toBe(0.0)->and($balance->pending)->toBe(0.0);
});

test('releasing a legacy request preserves other requests pending days after a late allocation', function () {
    $first = LeaveRequest::query()->create([...$this->data, 'total_days' => 2]);
    $second = LeaveRequest::query()->create([
        ...$this->data, 'start_date' => '2027-04-07', 'end_date' => '2027-04-07',
        'request_type' => 'firsthalf', 'total_days' => 0.5,
    ]);
    LeaveRequest::query()->create([
        ...$this->data, 'start_date' => '2026-04-06', 'end_date' => '2026-04-06',
        'total_days' => 1,
    ]);
    LeaveRequest::query()->create([
        ...$this->data, 'status' => 'rejected', 'total_days' => 5,
    ]);
    $balance = LeaveBalance::query()->create([
        'employee_id' => $this->employee->id, 'leave_type_id' => $this->type->id,
        'year' => 2027, 'allocated' => 10, 'balance' => 10, 'pending' => 0.5,
    ]);
    $service = app(LeaveRequestBalanceService::class);
    DB::transaction(function () use ($service, $first): void {
        $service->releasePending($first);
        $first->update(['status' => 'cancelled']);
    });
    expect($balance->refresh()->pending)->toBe(0.5)
        ->and($second->refresh()->status)->toBe('applied')
        ->and(Schema::hasColumn('leave_requests', 'pending_reserved_days'))->toBeFalse();
});

test('balance disabled policies remain exempt from allocation and deductions', function () {
    $this->policy->update(['allow_balance' => false]);
    submitBalanceTestLeave($this, 'hr web', [...$this->data, 'status' => 'approved'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $leave = LeaveRequest::query()->where('employee_id', $this->employee->id)->firstOrFail();
    $balance = LeaveBalance::query()->create([
        'employee_id' => $this->employee->id, 'leave_type_id' => $this->type->id,
        'year' => 2027, 'allocated' => 10, 'balance' => 10, 'used' => 0,
    ]);
    $this->post(route('leave-requests.cancel', $leave))->assertRedirect()->assertSessionHasNoErrors();
    expect($balance->refresh()->balance)->toBe(10.0)
        ->and($balance->used)->toBe(0.0)->and($balance->pending)->toBe(0.0);
});
