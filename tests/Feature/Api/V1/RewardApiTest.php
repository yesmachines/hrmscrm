<?php

use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Support\SalesCrmRoles;
use App\Support\Xlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    DB::connection('salescrm')->table('personal_access_tokens')->delete();

    // Ensure HR role exists
    if (! DB::connection('salescrm')->table('roles')->where('name', 'hr')->exists()) {
        DB::connection('salescrm')->table('roles')->insert([
            'name' => 'hr',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    if (! DB::connection('salescrm')->table('roles')->where('name', 'finance')->exists()) {
        DB::connection('salescrm')->table('roles')->insert([
            'name' => 'finance',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // Create HR User
    $this->hrUser = SalesCrmUser::query()->create([
        'name' => 'HR Manager',
        'email' => 'hr.reward.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    SalesCrmRoles::assignRoles($this->hrUser->id, ['hr']);
    $this->hrEmployee = Employee::query()->create([
        'user_id' => $this->hrUser->id,
        'emp_num' => 'HR-'.uniqid(),
        'designation' => 'HR Specialist',
        'division' => 'Corporate',
        'status' => 1,
    ]);
    $this->hrToken = $this->hrUser->createToken('hr_test')->plainTextToken;

    // Create a regular employee user
    $this->regularUser = SalesCrmUser::query()->create([
        'name' => 'Standard Employee',
        'email' => 'emp.reward.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    $this->regularEmployee = Employee::query()->create([
        'user_id' => $this->regularUser->id,
        'emp_num' => 'EMP-'.uniqid(),
        'designation' => 'Software Engineer',
        'division' => 'Engineering',
        'status' => 1,
    ]);
    $this->regularToken = $this->regularUser->createToken('emp_test')->plainTextToken;
});

test('reward categories can be searched by name or short code', function () {
    $name = 'Unique Award '.uniqid();
    $shortCode = strtoupper(substr(sha1($name), 0, 10));

    RewardCategory::factory()->create([
        'reward_name' => $name,
        'short_code' => $shortCode,
    ]);

    $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards/categories?search='.$shortCode)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.reward_name', $name);
});

test('authenticated users can list reward statuses with total counts', function () {
    $this->getJson('/api/v1/rewards/statuses')->assertUnauthorized();

    $category = RewardCategory::factory()->create();

    Reward::factory()->count(2)->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'status' => 'pending',
    ]);
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'status' => 'approved',
        'payment_status' => 'paid',
    ]);
    // Other employee's rewards must not be included in the authenticated employee's counts.
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'status' => 'approved',
    ]);

    $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards/statuses')
        ->assertOk()
        ->assertJsonPath('data.statuses.0.value', 'pending')
        ->assertJsonPath('data.statuses.0.total_count', 2)
        ->assertJsonPath('data.statuses.1.value', 'approved')
        ->assertJsonPath('data.statuses.1.total_count', 1)
        ->assertJsonPath('data.statuses.2.value', 'rejected')
        ->assertJsonPath('data.statuses.2.total_count', 0)
        ->assertJsonCount(4, 'data.statuses')
        ->assertJsonCount(4, 'data.payment_statuses');
});

test('hr user can list all rewards across employees via hr endpoint', function () {
    $category = RewardCategory::factory()->create();

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 3000,
        'status' => 'approved',
    ]);

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'amount' => 5000,
        'status' => 'pending',
    ]);

    $response = $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/rewards');

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.total', 2);
});

test('hr user can search rewards by employee name across the sales crm connection', function () {
    $this->regularUser->name = 'Jishnu Jayakumar';
    $this->regularUser->save();

    $category = RewardCategory::factory()->create();

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
    ]);

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
    ]);

    $response = $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/rewards?search=Jishnu%20Jayakumar');

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.submitted_by', $this->regularEmployee->id);
});

test('hr user can filter all rewards by year and month via hr endpoint', function () {
    $category = RewardCategory::factory()->create();

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 1000,
        'status' => 'approved',
        'submitted_date' => '2026-11-05',
    ]);

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'amount' => 2000,
        'status' => 'approved',
        'submitted_date' => '2026-10-05',
    ]);

    $response = $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/rewards?year=2026&month=11&category_id='.$category->id);

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.amount', '1000.00');
});

test('employee and HR reward lists can filter by day month and year', function () {
    $category = RewardCategory::factory()->create();

    foreach ([
        [$this->regularEmployee->id, '2026-11-05'],
        [$this->regularEmployee->id, '2026-11-06'],
        [$this->regularEmployee->id, '2025-11-05'],
    ] as [$employeeId, $submittedDate]) {
        Reward::factory()->create([
            'category_id' => $category->id,
            'submitted_by' => $employeeId,
            'submitted_date' => $submittedDate,
        ]);
    }

    $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards?day=5&month=11&year=2026')
        ->assertOk()
        ->assertJsonPath('data.total', 1);

    Auth::forgetGuards();

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/rewards?day=5&month=11&year=2026')
        ->assertOk()
        ->assertJsonPath('data.total', 1);
});

test('regular employee can view other employees achieved rewards but not pending or rejected ones', function () {
    $category = RewardCategory::factory()->create();

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'amount' => 4000,
        'status' => 'approved',
    ]);

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'amount' => 6000,
        'status' => 'approved',
        'payment_status' => 'paid',
    ]);

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'amount' => 9000,
        'status' => 'pending',
    ]);

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'amount' => 1500,
        'status' => 'rejected',
    ]);

    $response = $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards/achievers');

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.total', 2);

    $amounts = collect($response->json('data.data'))->pluck('amount')->sort()->values()->all();
    expect($amounts)->toBe(['4000.00', '6000.00']);
});

test('regular employee achievers endpoint filters by category, year and month', function () {
    $category = RewardCategory::factory()->create();
    $otherCategory = RewardCategory::factory()->create();

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'amount' => 2500,
        'status' => 'approved',
        'payment_status' => 'paid',
        'submitted_date' => '2026-11-10',
    ]);

    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'amount' => 3500,
        'status' => 'approved',
        'submitted_date' => '2026-10-10',
    ]);

    Reward::factory()->create([
        'category_id' => $otherCategory->id,
        'submitted_by' => $this->hrEmployee->id,
        'amount' => 7000,
        'status' => 'approved',
        'payment_status' => 'paid',
        'submitted_date' => '2026-11-10',
    ]);

    $response = $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards/achievers?category_id='.$category->id.'&year=2026&month=11');

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.amount', '2500.00');
});

test('hr user can add an existing approved reward for an employee via hr endpoint', function () {
    $category = RewardCategory::factory()->create(['reward_name' => 'Spot Bonus', 'short_code' => 'SPOT']);

    $payload = [
        'employee_id' => $this->regularEmployee->id,
        'category_id' => $category->id,
        'amount' => 4500,
        'currency' => 'AED',
        'status' => 'approved',
        'submitted_date' => '2026-01-10',
        'description' => 'Spot bonus for critical client bug resolution during outage.',
        'comments' => 'Awarded by CTO and approved.',
    ];

    $response = $this->withToken($this->hrToken)
        ->postJson('/api/v1/hr/rewards', $payload);

    $response->assertCreated()
        ->assertJsonPath('statusCode', 201)
        ->assertJsonPath('data.submitted_by', $this->regularEmployee->id)
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.amount', '4500.00');

    $this->assertDatabaseHas('rewards', [
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 4500,
        'currency' => 'AED',
        'status' => 'approved',
    ]);

    $reward = Reward::latest('id')->first();
    $this->assertDatabaseHas('reward_approval_statuses', [
        'reward_id' => $reward->id,
        'status' => 'approved',
        'done_by' => $this->hrUser->id,
        'comments' => 'Awarded by CTO and approved.',
    ]);
});

test('hr user can add an existing paid reward for an employee via hr endpoint', function () {
    $category = RewardCategory::factory()->create(['reward_name' => 'Annual Award', 'short_code' => 'ANNUAL']);

    $payload = [
        'employee_id' => $this->regularEmployee->id,
        'category_id' => $category->id,
        'amount' => 15000,
        'currency' => 'AED',
        'status' => 'paid',
        'submitted_date' => '2025-11-20',
        'description' => 'Existing Annual Best Contributor Award 2025.',
        'comments' => 'Disbursed in November payroll.',
    ];

    $response = $this->withToken($this->hrToken)
        ->postJson('/api/v1/hr/rewards', $payload);

    $response->assertCreated()
        ->assertJsonPath('statusCode', 201)
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.payment_status', 'paid');

    $reward = Reward::latest('id')->first();
    expect($reward->status)->toBe('approved')
        ->and($reward->payment_status)->toBe('paid');
    expect($reward->submitted_date->format('Y-m-d'))->toBe('2025-11-20');

    $this->assertDatabaseHas('reward_approval_statuses', [
        'reward_id' => $reward->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'done_by' => $this->hrUser->id,
        'comments' => 'Disbursed in November payroll.',
    ]);
});

test('hr user can view specific reward details via hr endpoint', function () {
    $category = RewardCategory::factory()->create();

    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 2500,
        'status' => 'pending',
    ]);

    $response = $this->withToken($this->hrToken)
        ->getJson("/api/v1/hr/rewards/{$reward->id}");

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.id', $reward->id)
        ->assertJsonPath('data.submitted_by', $this->regularEmployee->id);
});

test('regular employee without hr role cannot access hr rewards endpoints', function () {
    $response = $this->withToken($this->regularToken)
        ->getJson('/api/v1/hr/rewards');

    $response->assertForbidden();

    $this->withToken($this->regularToken)
        ->getJson('/api/v1/hr/rewards/recognition')
        ->assertForbidden();
});

test('regular employee can view their own rewards and apply via standard endpoint', function () {
    $category = RewardCategory::factory()->create();

    // Reward for regular employee
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'status' => 'pending',
    ]);

    // Reward for another employee
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->hrEmployee->id,
        'status' => 'pending',
    ]);

    $response = $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards');

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.total', 1); // Only their own!
});

test('employee and HR reward payloads name status dates date', function () {
    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'status' => 'approved',
        'payment_status' => 'paid',
    ]);
    $reward->approvalStatuses()->createMany([
        [
            'done_by' => $this->hrUser->id,
            'done_on' => '2026-06-03 09:00:00',
            'status' => 'approved',
            'payment_status' => 'OTP',
            'currency' => 'AED',
        ],
        [
            'done_by' => $this->hrUser->id,
            'done_on' => '2026-06-08 09:00:00',
            'status' => 'approved',
            'payment_status' => 'paid',
            'currency' => 'AED',
        ],
    ]);

    $employeeResponse = $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards')
        ->assertOk();

    Auth::forgetGuards();

    $hrResponse = $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/rewards')
        ->assertOk();

    foreach ([
        $employeeResponse->json('data.data.0.approval_statuses'),
        $hrResponse->json('data.data.0.approval_statuses'),
    ] as $statuses) {
        expect($statuses)->toHaveCount(2);
        foreach ($statuses as $status) {
            expect($status)->toHaveKey('date')
                ->and($status)->not->toHaveKey('done_on');
        }
    }
});

test('employee and HR reward lists include per-status amount and count totals', function () {
    $category = RewardCategory::factory()->create();

    foreach ([
        [$this->regularEmployee->id, 'pending', 'not_applicable', 100],
        [$this->regularEmployee->id, 'pending', 'not_applicable', 50],
        [$this->regularEmployee->id, 'approved', 'OTP', 200],
        [$this->hrEmployee->id, 'approved', 'paid', 300],
    ] as [$employeeId, $status, $paymentStatus, $amount]) {
        Reward::factory()->create([
            'category_id' => $category->id,
            'submitted_by' => $employeeId,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'amount' => $amount,
        ]);
    }

    $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards?per_page=1')
        ->assertOk()
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.total_amount_pending', 150)
        ->assertJsonPath('data.total_count_pending', 2)
        ->assertJsonPath('data.total_amount_approved', 200)
        ->assertJsonPath('data.total_count_approved', 1)
        ->assertJsonPath('data.total_amount_paid', 0)
        ->assertJsonPath('data.total_count_paid', 0);

    Auth::forgetGuards();

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/rewards?per_page=1')
        ->assertOk()
        ->assertJsonPath('data.total', 4)
        ->assertJsonPath('data.total_amount_claim', 650)
        ->assertJsonPath('data.total_count_claim', 4)
        ->assertJsonPath('data.total_amount_pending', 150)
        ->assertJsonPath('data.total_count_pending', 2)
        ->assertJsonPath('data.total_amount_approved', 500)
        ->assertJsonPath('data.total_count_approved', 2)
        ->assertJsonPath('data.total_amount_otp', 200)
        ->assertJsonPath('data.total_count_otp', 1)
        ->assertJsonPath('data.total_amount_paid', 300)
        ->assertJsonPath('data.total_count_paid', 1);
});

test('finance user can mark reward as paid via hr status endpoint', function () {
    $financeUser = SalesCrmUser::query()->create([
        'name' => 'Finance Manager',
        'email' => 'fin.reward.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    SalesCrmRoles::assignRoles($financeUser->id, ['finance']);
    $financeToken = $financeUser->createToken('fin_test')->plainTextToken;

    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 8000,
        'status' => 'approved',
    ]);

    $response = $this->withToken($financeToken)
        ->postJson("/api/v1/hr/rewards/{$reward->id}/status", [
            'status' => 'paid',
            'comments' => 'Paid via direct bank deposit ref #883921.',
        ]);

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.payment_status', 'paid');

    expect($reward->fresh()->status)->toBe('approved')
        ->and($reward->fresh()->payment_status)->toBe('paid');
    $this->assertDatabaseHas('reward_approval_statuses', [
        'reward_id' => $reward->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'done_by' => $financeUser->id,
        'comments' => 'Paid via direct bank deposit ref #883921.',
    ]);
});

test('hr user can reject reward with reason via hr status endpoint', function () {
    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'status' => 'pending',
    ]);

    $response = $this->withToken($this->hrToken)
        ->postJson("/api/v1/hr/rewards/{$reward->id}/status", [
            'status' => 'rejected',
            'comments' => 'Insufficient documentation provided.',
        ]);

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.status', 'rejected');

    expect($reward->fresh()->status)->toBe('rejected');
});

test('hr user can download bulk import csv or excel template', function () {
    $responseExcel = $this->withToken($this->hrToken)
        ->get('/api/v1/hr/rewards/template?format=excel');

    $responseExcel->assertOk()
        ->assertHeader('Content-Type', Xlsx::MIME_TYPE)
        ->assertHeader('Content-Disposition', 'attachment; filename="rewards_bulk_import_template.xlsx"');
    $rows = readXlsxContents($responseExcel->getContent());
    expect($rows[0]['cells'][0])->toBe('EMP ID');

    $responseCsv = $this->withToken($this->hrToken)
        ->get('/api/v1/hr/rewards/template?format=csv');

    $responseCsv->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $content = $responseCsv->getContent();
    expect($content)->toContain('employee_identifier,category,amount,currency,award_date,status,description,comments');
});

test('hr user can bulk import rewards via csv', function () {
    $category = RewardCategory::factory()->create([
        'reward_name' => 'Monthly Star',
        'status' => 1,
    ]);

    $csvContent = "employee_identifier,category,amount,currency,award_date,status,description,comments\n"
        ."{$this->regularEmployee->emp_num},Monthly Star,1200,AED,2026-11-10,approved,Great job on delivery,Batch import test\n";

    $file = UploadedFile::fake()->createWithContent('rewards.csv', $csvContent);

    $response = $this->withToken($this->hrToken)
        ->postJson('/api/v1/hr/rewards/bulk-import', [
            'file' => $file,
        ]);

    if ($response->status() !== 200) {
        fwrite(STDERR, json_encode($response->json()).PHP_EOL);
    }

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.imported_count', 1)
        ->assertJsonPath('data.failed_count', 0);

    $this->assertDatabaseHas('rewards', [
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 1200,
        'status' => 'approved',
        'description' => 'Great job on delivery',
    ]);
});

test('employee can fetch their reward summary stats for mobile dashboard', function () {
    $category = RewardCategory::factory()->create();

    // Reward this month
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 500,
        'status' => 'approved',
        'submitted_date' => now()->startOfMonth()->addDays(2),
    ]);

    // Reward earlier this year
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 1000,
        'status' => 'approved',
        'payment_status' => 'paid',
        'submitted_date' => now()->startOfYear()->addDays(10),
    ]);

    // Reward from previous year (should count only towards lifetime total)
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 800,
        'status' => 'approved',
        'payment_status' => 'paid',
        'submitted_date' => now()->subYears(2)->toDateString(),
    ]);

    // Pending nomination (should not be counted in earned amounts)
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $this->regularEmployee->id,
        'amount' => 300,
        'status' => 'pending',
        'submitted_date' => now()->toDateString(),
    ]);

    $response = $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards/summary');

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.selected_month.amount', 500)
        ->assertJsonPath('data.selected_month.count', 1)
        ->assertJsonPath('data.selected_year.amount', 1500)
        ->assertJsonPath('data.selected_year.count', 2)
        ->assertJsonPath('data.total_rewards.amount', 2300)
        ->assertJsonPath('data.total_rewards.count', 3)
        ->assertJsonPath('data.pending_rewards_count', 1);

    // Test with specific year filter
    $responseFiltered = $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards/summary?year='.(now()->year - 2));

    $responseFiltered->assertOk()
        ->assertJsonPath('data.selected_year.amount', 800)
        ->assertJsonPath('data.selected_year.count', 1);

    // Test filtering employee personal list endpoint
    $responseList = $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards?status=approved');

    $responseList->assertOk()
        ->assertJsonPath('data.total', 1);

    // Test unified dashboard endpoint with rewards key and listing
    $responseDashboard = $this->withToken($this->regularToken)
        ->getJson('/api/v1/dashboard');

    $responseDashboard->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.employee.emp_num', $this->regularEmployee->emp_num)
        ->assertJsonPath('data.rewards.this_month.amount', 500)
        ->assertJsonPath('data.rewards.this_year.amount', 1500)
        ->assertJsonPath('data.rewards.total_rewards.amount', 2300)
        ->assertJsonPath('data.rewards.total_rewards.count', 3)
        ->assertJsonCount(4, 'data.rewards.list')
        ->assertJsonMissingPath('data.recognition');
});

test('employee can fetch recognition recipients for last quarter and last month', function () {
    config(['filesystems.salescrm_asset_url' => 'https://salescrm.example.test/storage/']);
    $this->regularEmployee->update(['image_url' => 'employees/Regular Photo.jpg']);
    $this->hrEmployee->update(['image_url' => 'https://images.example.test/hr.jpg']);

    $categories = [];

    foreach ([
        'GOAT' => 'G.O.A.T',
        'STAR-OF-QUARTER' => 'Star of the Quarter',
        'INDUSTRIAL-PHOTOGRAPHY' => 'Industrial Photography Reward',
    ] as $shortCode => $rewardName) {
        $categories[$shortCode] = RewardCategory::factory()->create([
            'reward_name' => $rewardName,
            'short_code' => $shortCode,
        ]);
    }

    $additionalEmployees = [];
    foreach (['earlier', 'latest'] as $recipient) {
        $user = SalesCrmUser::factory()->create();
        $additionalEmployees[$recipient] = $this->regularEmployee->replicate()->fill([
            'user_id' => $user->id,
            'emp_num' => 'EMP-'.uniqid(),
            'image_url' => null,
        ]);
        $additionalEmployees[$recipient]->save();
    }

    $latestEmployee = $additionalEmployees['latest'];
    $lastQuarterStart = now()->subQuarterNoOverflow()->startOfQuarter();
    $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth();

    // GOAT (last quarter: approved + paid included, pending & current quarter excluded)
    Reward::factory()->create([
        'category_id' => $categories['GOAT']->id,
        'submitted_by' => $this->regularEmployee->id,
        'status' => 'approved',
        'submitted_date' => $lastQuarterStart->copy()->addDays(5),
    ]);
    Reward::factory()->create([
        'category_id' => $categories['GOAT']->id,
        'submitted_by' => $this->hrEmployee->id,
        'status' => 'pending',
        'submitted_date' => $lastQuarterStart->copy()->addDays(10),
    ]);
    Reward::factory()->create([
        'category_id' => $categories['GOAT']->id,
        'submitted_by' => $latestEmployee->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'submitted_date' => now()->startOfQuarter()->addDays(1),
    ]);

    // STAR-OF-QUARTER (last quarter, returns null when none in last quarter)
    Reward::factory()->create([
        'category_id' => $categories['STAR-OF-QUARTER']->id,
        'submitted_by' => $this->regularEmployee->id,
        'status' => 'approved',
        'submitted_date' => now()->startOfQuarter()->addDays(2),
    ]);

    // INDUSTRIAL-PHOTOGRAPHY (last month, up to 3 unique recipients, newest first)
    Reward::factory()->create([
        'category_id' => $categories['INDUSTRIAL-PHOTOGRAPHY']->id,
        'submitted_by' => $latestEmployee->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'submitted_date' => $lastMonthStart->copy()->addDays(6),
    ]);
    Reward::factory()->create([
        'category_id' => $categories['INDUSTRIAL-PHOTOGRAPHY']->id,
        'submitted_by' => $this->regularEmployee->id,
        'status' => 'approved',
        'submitted_date' => $lastMonthStart->copy()->addDays(4),
    ]);
    Reward::factory()->create([
        'category_id' => $categories['INDUSTRIAL-PHOTOGRAPHY']->id,
        'submitted_by' => $this->hrEmployee->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'submitted_date' => $lastMonthStart->copy()->addDays(2),
    ]);
    Reward::factory()->create([
        'category_id' => $categories['INDUSTRIAL-PHOTOGRAPHY']->id,
        'submitted_by' => $additionalEmployees['earlier']->id,
        'status' => 'approved',
        'submitted_date' => $lastMonthStart->copy()->addDay(),
    ]);
    // Current month Industrial Photography should not be included
    Reward::factory()->create([
        'category_id' => $categories['INDUSTRIAL-PHOTOGRAPHY']->id,
        'submitted_by' => $additionalEmployees['earlier']->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'submitted_date' => now()->startOfMonth()->addDay(),
    ]);

    $response = $this->withToken($this->regularToken)
        ->getJson('/api/v1/rewards/recognition');

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonMissingPath('data.EXCEPTIONAL-PERFORMANCE')
        ->assertJsonMissingPath('data.GB-PLUS')
        ->assertJsonPath('data.GOAT.id', $categories['GOAT']->id)
        ->assertJsonPath('data.GOAT.name', 'G.O.A.T')
        ->assertJsonCount(1, 'data.GOAT.employees')
        ->assertJsonPath('data.GOAT.employees.0.id', $this->regularEmployee->id)
        ->assertJsonPath('data.GOAT.employees.0.image', 'https://salescrm.example.test/storage/employees/Regular%20Photo.jpg')
        ->assertJsonPath('data.STAR-OF-QUARTER.id', $categories['STAR-OF-QUARTER']->id)
        ->assertJsonPath('data.STAR-OF-QUARTER.name', 'Star of the Quarter')
        ->assertJsonPath('data.STAR-OF-QUARTER.employees', null)
        ->assertJsonPath('data.INDUSTRIAL-PHOTOGRAPHY.id', $categories['INDUSTRIAL-PHOTOGRAPHY']->id)
        ->assertJsonPath('data.INDUSTRIAL-PHOTOGRAPHY.name', 'Industrial Photography Reward')
        ->assertJsonPath('data.INDUSTRIAL-PHOTOGRAPHY.employees', [
            [
                'id' => $latestEmployee->id,
                'name' => $latestEmployee->user->name,
                'image' => null,
                'submitted_date' => $lastMonthStart->copy()->addDays(6)->toDateString(),
            ],
            [
                'id' => $this->regularEmployee->id,
                'name' => $this->regularUser->name,
                'image' => 'https://salescrm.example.test/storage/employees/Regular%20Photo.jpg',
                'submitted_date' => $lastMonthStart->copy()->addDays(4)->toDateString(),
            ],
            [
                'id' => $this->hrEmployee->id,
                'name' => $this->hrUser->name,
                'image' => 'https://images.example.test/hr.jpg',
                'submitted_date' => $lastMonthStart->copy()->addDays(2)->toDateString(),
            ],
        ]);

    Auth::forgetGuards();

    $hrResponse = $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/rewards/recognition');

    $hrResponse->assertOk()
        ->assertJsonPath('data.GOAT.id', $categories['GOAT']->id)
        ->assertJsonPath('data.INDUSTRIAL-PHOTOGRAPHY.employees', $response->json('data.INDUSTRIAL-PHOTOGRAPHY.employees'));
});
