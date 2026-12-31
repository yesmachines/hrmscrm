<?php

use App\Models\Deduction;
use App\Models\DeductionRecovery;
use App\Models\DeductionType;
use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Support\SalesCrmRoles;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->hrUser = SalesCrmUser::query()->create([
        'name' => 'HR Manager',
        'email' => 'hr.ded.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    SalesCrmRoles::assignRoles($this->hrUser->id, ['hr']);
    $this->hrToken = $this->hrUser->createToken('hr_test')->plainTextToken;

    $this->regularUser = SalesCrmUser::query()->create([
        'name' => 'Standard Employee',
        'email' => 'emp.ded.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    $this->regularEmployee = Employee::query()->create([
        'user_id' => $this->regularUser->id,
        'emp_num' => 'EMP-DED-'.uniqid(),
        'designation' => 'Engineer',
        'division' => 'Engineering',
        'status' => 1,
    ]);
    $this->regularToken = $this->regularUser->createToken('emp_test')->plainTextToken;

    $this->otherUser = SalesCrmUser::query()->create([
        'name' => 'Other Employee',
        'email' => 'other.ded.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    $this->otherEmployee = Employee::query()->create([
        'user_id' => $this->otherUser->id,
        'emp_num' => 'EMP-OTH-'.uniqid(),
        'designation' => 'Technician',
        'division' => 'Service',
        'status' => 1,
    ]);
});

test('authenticated employee can list deduction statuses', function () {
    $this->getJson('/api/v1/deductions/statuses')->assertUnauthorized();

    $this->withToken($this->regularToken)
        ->getJson('/api/v1/deductions/statuses')
        ->assertOk()
        ->assertJsonPath('data.statuses.0', ['value' => 'pending', 'label' => 'Pending'])
        ->assertJsonPath('data.statuses.1', ['value' => 'active', 'label' => 'Active'])
        ->assertJsonPath('data.statuses.2', ['value' => 'completed', 'label' => 'Completed'])
        ->assertJsonPath('data.statuses.3', ['value' => 'cancelled', 'label' => 'Cancelled'])
        ->assertJsonCount(4, 'data.statuses');
});

test('authenticated employee can list active deduction types', function () {
    $this->getJson('/api/v1/deductions/types')->assertUnauthorized();

    DeductionType::query()->create([
        'deduction_name' => 'Loan Recovery',
        'short_code' => 'LOAN-API',
        'status' => 1,
    ]);
    DeductionType::query()->create([
        'deduction_name' => 'Inactive Type',
        'short_code' => 'INACT-API',
        'status' => 0,
    ]);

    $this->withToken($this->regularToken)
        ->getJson('/api/v1/deductions/types?search=LOAN-API')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.short_code', 'LOAN-API');
});

test('employee can list their own deductions with recovery summary and view detail', function () {
    $type = DeductionType::query()->create([
        'deduction_name' => 'Salary Advance',
        'short_code' => 'SAL-ADV',
        'status' => 1,
    ]);

    $deduction = Deduction::query()->create([
        'deduction_type_id' => $type->id,
        'employee_id' => $this->regularEmployee->id,
        'deduction_no' => 'DED-2026-9001',
        'total_amount' => 1000,
        'currency' => 'AED',
        'paid_back' => 'installment',
        'through_months' => 2,
        'installment_amount' => 500,
        'created_by' => $this->hrUser->id,
        'status' => 'active',
    ]);

    DeductionRecovery::query()->create([
        'deduction_id' => $deduction->id,
        'recovery_source' => 'reward',
        'source_id' => 1,
        'recovered_amount' => 300,
        'currency' => 'AED',
        'recovered_on' => now()->toDateString(),
        'processed_by' => $this->hrUser->id,
    ]);

    $otherDeduction = Deduction::query()->create([
        'deduction_type_id' => $type->id,
        'employee_id' => $this->otherEmployee->id,
        'deduction_no' => 'DED-2026-9002',
        'total_amount' => 500,
        'currency' => 'AED',
        'paid_back' => 'one_time',
        'installment_amount' => 0,
        'created_by' => $this->hrUser->id,
        'status' => 'active',
    ]);

    $this->withToken($this->regularToken)
        ->getJson('/api/v1/deductions')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.total_deductions', 1000)
        ->assertJsonPath('data.total_recovered', 300)
        ->assertJsonPath('data.balance_to_recover', 700)
        ->assertJsonPath('data.data.0.balance_to_recover', 700);

    // Summary totals stay unfiltered when a status filter is applied
    $this->withToken($this->regularToken)
        ->getJson('/api/v1/deductions?status=completed')
        ->assertOk()
        ->assertJsonPath('data.total', 0)
        ->assertJsonPath('data.total_deductions', 1000)
        ->assertJsonPath('data.total_recovered', 300)
        ->assertJsonPath('data.balance_to_recover', 700);

    $this->withToken($this->regularToken)
        ->getJson("/api/v1/deductions/{$deduction->id}")
        ->assertOk()
        ->assertJsonPath('data.deduction_no', 'DED-2026-9001')
        ->assertJsonPath('data.recovered_amount', 300)
        ->assertJsonPath('data.balance_to_recover', 700)
        ->assertJsonCount(1, 'data.recoveries');

    $this->withToken($this->regularToken)
        ->getJson("/api/v1/deductions/{$otherDeduction->id}")
        ->assertNotFound();
});

test('hr user can create, update, and recover deduction from an approved reward via API', function () {
    $type = DeductionType::query()->create([
        'deduction_name' => 'Equipment Damage',
        'short_code' => 'EQP-DMG',
        'status' => 1,
    ]);

    $createResponse = $this->withToken($this->hrToken)
        ->postJson('/api/v1/hr/deductions', [
            'deduction_type_id' => $type->id,
            'employee_id' => $this->regularEmployee->id,
            'total_amount' => 600,
            'currency' => 'AED',
            'paid_back' => 'one_time',
            'status' => 'pending',
            'remark' => 'Broken scanner',
        ])
        ->assertCreated()
        ->assertJsonPath('data.total_amount', 600)
        ->assertJsonPath('data.status', 'pending');

    $deductionId = $createResponse->json('data.id');

    $this->withToken($this->hrToken)
        ->patchJson("/api/v1/hr/deductions/{$deductionId}", [
            'status' => 'active',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'active');

    $rewardCategory = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $rewardCategory->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 1000,
        'approval_amount' => 1000,
        'remaining_payable' => 1000,
        'status' => 'approved',
        'payment_status' => 'OTP',
    ]);

    $this->withToken($this->hrToken)
        ->postJson('/api/v1/hr/deductions/recover', [
            'employee_id' => $this->regularEmployee->id,
            'source_type' => 'reward',
            'source_ids' => [$reward->id],
            'applications' => [
                ['deduction_id' => $deductionId, 'amount' => 600],
            ],
            'remark' => 'Recovered from reward',
        ])
        ->assertOk();

    expect(Deduction::query()->findOrFail($deductionId)->status)->toBe('completed');
});

test('wallet API includes deductions summary and OTP/OTPAD reward balance', function () {
    $type = DeductionType::query()->create([
        'deduction_name' => 'Loan',
        'short_code' => 'LOAN-WAL',
        'status' => 1,
    ]);

    $deduction = Deduction::query()->create([
        'deduction_type_id' => $type->id,
        'employee_id' => $this->regularEmployee->id,
        'deduction_no' => 'DED-2026-9010',
        'total_amount' => 1000,
        'currency' => 'AED',
        'paid_back' => 'one_time',
        'installment_amount' => 0,
        'created_by' => $this->hrUser->id,
        'status' => 'active',
    ]);

    DeductionRecovery::query()->create([
        'deduction_id' => $deduction->id,
        'recovery_source' => 'reward',
        'source_id' => 1,
        'recovered_amount' => 250,
        'currency' => 'AED',
        'recovered_on' => now()->toDateString(),
        'processed_by' => $this->hrUser->id,
    ]);

    $rewardCategory = RewardCategory::factory()->create();
    Reward::factory()->create([
        'category_id' => $rewardCategory->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 1000,
        'approval_amount' => 1000,
        'total_deduction' => 100,
        'total_paid' => 300,
        'remaining_payable' => 600,
        'status' => 'approved',
        'payment_status' => 'OTPAD',
        'submitted_date' => '2026-10-15',
    ]);

    $this->withToken($this->regularToken)
        ->getJson('/api/v1/wallet')
        ->assertOk()
        ->assertJsonPath('data.rewards.main_amount', 1000)
        ->assertJsonPath('data.rewards.sub_amount', 600)
        ->assertJsonPath('data.rewards.claim_count', 1)
        ->assertJsonPath('data.deductions.total_amount', 1000)
        ->assertJsonPath('data.deductions.recovered_amount', 250)
        ->assertJsonPath('data.deductions.balance_to_recover', 750)
        ->assertJsonPath('data.deductions.deduction_count', 1);
});
