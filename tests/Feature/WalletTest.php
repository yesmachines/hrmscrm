<?php

use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\MonthlySalary;
use App\Models\Organisation;
use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Support\SalesCrmRoles;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function createWalletTestEmployee(string $role = 'employee'): array
{
    $organisation = Organisation::query()->create([
        'org_name' => 'Wallet Org '.Str::random(5),
        'short_name' => 'WAL-'.Str::upper(Str::random(4)),
        'status' => 1,
    ]);

    $user = SalesCrmUser::query()->create([
        'name' => 'Wallet User '.Str::random(4),
        'email' => 'wallet.'.Str::lower(Str::random(8)).'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);

    if ($role !== 'employee') {
        SalesCrmRoles::assignRoles($user->id, [$role]);
    }

    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'organisation_id' => $organisation->id,
        'emp_num' => 'WAL-'.Str::upper(Str::random(6)),
        'designation' => 'Engineer',
        'division' => 'Engineering',
        'status' => 1,
    ]);

    return [$user, $employee, $organisation];
}

test('employee wallet api calculates salary rewards benefits and net average per month till oct cutoff', function () {
    config()->set('params.wallet.cutoff_month', '2026-10');

    [$user, $employee, $organisation] = createWalletTestEmployee();
    Sanctum::actingAs($user);

    // Active salaries up to Oct 2026 (should be included: 20,000)
    MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 10000,
        'net_salary' => 8500,
        'currency' => 'AED',
        'salary_month' => '2026-09-01',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ]);
    MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 10000,
        'net_salary' => 8500,
        'currency' => 'AED',
        'salary_month' => '2026-10-01',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ]);
    // Draft salary & post-cutoff Nov salary (must be excluded)
    MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 5000,
        'net_salary' => 5000,
        'currency' => 'AED',
        'salary_month' => '2026-08-01',
        'status' => MonthlySalary::STATUS_DRAFT,
    ]);
    MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 10000,
        'net_salary' => 10000,
        'currency' => 'AED',
        'salary_month' => '2026-11-01',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ]);

    // Rewards: approved (1200) + paid (1000) up to Oct 2026 = 2200; pending (500) & Nov (900) excluded from earned
    $category = RewardCategory::factory()->create();
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'amount' => 1200,
        'status' => 'approved',
        'submitted_date' => '2026-05-10',
    ]);
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'amount' => 1000,
        'status' => 'paid',
        'submitted_date' => '2026-10-15',
    ]);
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'amount' => 500,
        'status' => 'pending',
        'submitted_date' => '2026-10-20',
    ]);
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'amount' => 900,
        'status' => 'paid',
        'submitted_date' => '2026-11-05',
    ]);

    // Benefits: approved (800) + paid (1000) up to Oct 2026 = 1800; submitted (400) & Nov (600) excluded
    $benefitType = BenefitType::factory()->create(['organisation_id' => $organisation->id]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $benefitType->id,
        'employee_id' => $employee->id,
        'amount' => 800,
        'currency' => 'AED',
        'status' => 'approved',
        'request_date' => '2026-04-01',
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $benefitType->id,
        'employee_id' => $employee->id,
        'amount' => 1000,
        'currency' => 'AED',
        'status' => 'paid',
        'request_date' => '2026-10-10',
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $benefitType->id,
        'employee_id' => $employee->id,
        'amount' => 400,
        'currency' => 'AED',
        'status' => 'submitted',
        'request_date' => '2026-10-12',
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $benefitType->id,
        'employee_id' => $employee->id,
        'amount' => 600,
        'currency' => 'AED',
        'status' => 'paid',
        'request_date' => '2026-11-02',
    ]);

    // Combined = 20000 + 2200 = 22200 (benefits excluded from average); Completed months = 10; Average = 2220.00
    $response = $this->getJson(route('api.v1.wallet'));

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.cutoff_month', '2026-10')
        ->assertJsonPath('data.cutoff_label', 'Till Oct-2026')
        ->assertJsonPath('data.completed_months', 10)
        ->assertJsonPath('data.salary.total_amount', 20000)
        ->assertJsonPath('data.salary.per_month', 2000)
        ->assertJsonPath('data.salary.latest_net_salary', 10000)
        ->assertJsonPath('data.rewards', [
            'main_amount' => 2200,
            'sub_amount' => 1200,
            'claim_count' => 2,
        ])
        ->assertJsonPath('data.benefits', [
            'main_amount' => 1800,
            'sub_amount' => 800,
            'claim_count' => 2,
        ])
        ->assertJsonPath('data.net_average_earning.combined_total', 22200)
        ->assertJsonPath('data.net_average_earning.combined_total_with_benefits', 24000)
        ->assertJsonPath('data.net_average_earning.per_month', 2220)
        ->assertJsonPath('data.net_average_earning.per_month_with_benefits', 2400);
});

test('hr user can view wallets net average earnings page in crm', function () {
    [$hrUser, $hrEmployee] = createWalletTestEmployee('hr');

    $this->actingAs($hrUser)
        ->get(route('wallets.average-earnings'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('wallets/average-earnings')
            ->has('records.data')
            ->where('completedMonths', 11)
        );
});

test('wallet divides by months worked from joining_date when employee joined in the cutoff year', function () {
    config()->set('params.wallet.cutoff_month', '2026-10');

    [$user, $employee] = createWalletTestEmployee();
    $employee->update(['joining_date' => '2026-03-15']);

    MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 8000,
        'net_salary' => 8000,
        'currency' => 'AED',
        'salary_month' => '2026-03-01',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ]);

    Sanctum::actingAs($user);

    // Joined March 2026 -> March..Oct = 8 months; 8000 / 8 = 1000.00
    $this->getJson(route('api.v1.wallet'))
        ->assertOk()
        ->assertJsonPath('data.completed_months', 8)
        ->assertJsonPath('data.net_average_earning.completed_months', 8)
        ->assertJsonPath('data.net_average_earning.per_month', 1000);
});

test('wallet api returns nov cutoff month with nov cutoff label by default and includes dec benefits', function () {
    config()->set('params.wallet.cutoff_month', '2026-11');

    [$user, $employee, $organisation] = createWalletTestEmployee();
    $benefitType = BenefitType::factory()->create(['organisation_id' => $organisation->id]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $benefitType->id,
        'employee_id' => $employee->id,
        'amount' => 6500,
        'net_amount' => 0,
        'currency' => 'AED',
        'status' => 'approved',
        'request_date' => '2026-12-15',
    ]);
    MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 5000,
        'net_salary' => 5000,
        'currency' => 'AED',
        'salary_month' => '2026-12-01',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ]);

    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.wallet'))
        ->assertOk()
        ->assertJsonPath('data.cutoff_month', '2026-11')
        ->assertJsonPath('data.cutoff_label', 'Till Nov-2026')
        ->assertJsonPath('data.net_average_earning.cutoff_label', 'Till Nov-2026')
        ->assertJsonPath('data.salary.total_amount', 0)
        ->assertJsonPath('data.benefits.main_amount', 6500)
        ->assertJsonPath('data.benefits.sub_amount', 6500);
});
