<?php

use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use Illuminate\Support\Facades\Hash;

test('benefits backfill command updates net_amount and history amounts', function () {
    $user = SalesCrmUser::query()->create([
        'name' => 'Benefit Backfill User',
        'email' => 'ben.backfill.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
    ]);
    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'BEN-BF-'.uniqid(),
        'designation' => 'Engineer',
        'division' => 'Tech',
        'status' => 1,
    ]);
    $org = Organisation::query()->create([
        'org_name' => 'Benefit Org',
        'short_name' => 'BORG',
        'status' => 1,
    ]);
    $type = BenefitType::factory()->create(['organisation_id' => $org->id]);

    $approved = BenefitRequest::query()->create([
        'benefit_type_id' => $type->id,
        'employee_id' => $employee->id,
        'request_no' => 'BEN-2026-9101',
        'amount' => 1200,
        'currency' => 'AED',
        'request_date' => '2026-11-10',
        'remarks' => 'Approved benefit',
        'status' => 'approved',
    ]);
    $approved->approvalStatuses()->create([
        'done_by' => $user->id,
        'done_on' => now(),
        'comments' => 'Approved.',
        'status' => 'approved',
        'amount' => 0,
        'currency' => 'AED',
    ]);

    $paid = BenefitRequest::query()->create([
        'benefit_type_id' => $type->id,
        'employee_id' => $employee->id,
        'request_no' => 'BEN-2026-9102',
        'amount' => 800,
        'currency' => 'USD',
        'request_date' => '2026-11-11',
        'remarks' => 'Paid benefit',
        'status' => 'paid',
    ]);
    $paid->approvalStatuses()->create([
        'done_by' => $user->id,
        'done_on' => now(),
        'comments' => 'Paid.',
        'status' => 'paid',
        'amount' => 0,
        'currency' => 'USD',
    ]);

    $rejected = BenefitRequest::query()->create([
        'benefit_type_id' => $type->id,
        'employee_id' => $employee->id,
        'request_no' => 'BEN-2026-9103',
        'amount' => 500,
        'currency' => 'AED',
        'request_date' => '2026-11-12',
        'remarks' => 'Rejected benefit',
        'status' => 'rejected',
    ]);
    $rejected->approvalStatuses()->create([
        'done_by' => $user->id,
        'done_on' => now(),
        'comments' => 'Rejected.',
        'status' => 'rejected',
        'amount' => 0,
        'currency' => 'AED',
    ]);

    $this->artisan('benefits:backfill-net-amount', ['--dry-run' => true])
        ->assertSuccessful();
    expect((float) $approved->fresh()->net_amount)->toBe(0.0);

    $this->artisan('benefits:backfill-net-amount')
        ->assertSuccessful();

    expect((float) $approved->fresh()->net_amount)->toBe(1200.0)
        ->and((float) $approved->approvalStatuses()->first()->amount)->toBe(1200.0)
        ->and((float) $paid->fresh()->net_amount)->toBe(800.0)
        ->and((float) $paid->approvalStatuses()->first()->amount)->toBe(800.0)
        ->and((float) $rejected->fresh()->net_amount)->toBe(0.0)
        ->and((float) $rejected->approvalStatuses()->first()->amount)->toBe(0.0);
});

test('benefits revert net amount command resets net_amount and approval status amount for target requests', function () {
    $user = SalesCrmUser::query()->create([
        'name' => 'Benefit Revert User',
        'email' => 'ben.revert.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
    ]);
    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'BEN-RV-'.uniqid(),
        'designation' => 'Engineer',
        'division' => 'Tech',
        'status' => 1,
    ]);
    $org = Organisation::query()->create([
        'org_name' => 'Benefit Revert Org',
        'short_name' => 'BRORG',
        'status' => 1,
    ]);
    $benefitType = BenefitType::factory()->create(['organisation_id' => $org->id]);

    $targetOne = BenefitRequest::factory()->create([
        'benefit_type_id' => $benefitType->id,
        'employee_id' => $employee->id,
        'request_no' => 'YM-BEN-1FRF5BBONBRI',
        'amount' => 5000,
        'net_amount' => 5000,
        'currency' => 'AED',
        'status' => 'approved',
    ]);
    $targetOne->approvalStatuses()->create([
        'done_by' => $user->id,
        'done_on' => now(),
        'comments' => 'Approved.',
        'status' => 'approved',
        'amount' => 5000,
        'currency' => 'AED',
    ]);

    $other = BenefitRequest::factory()->create([
        'benefit_type_id' => $benefitType->id,
        'employee_id' => $employee->id,
        'request_no' => 'YM-BEN-KEEP-ME',
        'amount' => 1000,
        'net_amount' => 1000,
        'currency' => 'AED',
        'status' => 'approved',
    ]);
    $other->approvalStatuses()->create([
        'done_by' => $user->id,
        'done_on' => now(),
        'comments' => 'Approved.',
        'status' => 'approved',
        'amount' => 1000,
        'currency' => 'AED',
    ]);

    $this->artisan('benefits:revert-net-amount', ['--dry-run' => true])
        ->assertSuccessful();
    expect((float) $targetOne->fresh()->net_amount)->toBe(5000.0);

    $this->artisan('benefits:revert-net-amount')
        ->assertSuccessful();

    expect((float) $targetOne->fresh()->net_amount)->toBe(0.0)
        ->and((float) $targetOne->approvalStatuses()->first()->amount)->toBe(0.0)
        ->and((float) $other->fresh()->net_amount)->toBe(1000.0)
        ->and((float) $other->approvalStatuses()->first()->amount)->toBe(1000.0);
});
