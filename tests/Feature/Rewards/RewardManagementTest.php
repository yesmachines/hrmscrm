<?php

use App\Models\Organisation;
use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use App\Support\Xlsx;
use Database\Seeders\RewardCategorySeeder;
use Illuminate\Http\UploadedFile;

test('reward category catalog can be seeded and obsolete categories pruned without losing claims', function () {
    $unusedCategory = RewardCategory::factory()->create([
        'reward_name' => 'Employee of the Month',
        'short_code' => 'EOM',
    ]);
    $categoryWithClaim = RewardCategory::factory()->create([
        'reward_name' => 'Old Reward',
        'short_code' => 'OLD-REWARD',
    ]);
    $claim = Reward::factory()->create(['category_id' => $categoryWithClaim->id]);
    $claim->delete();
    $renamedCategory = RewardCategory::factory()->create([
        'reward_name' => 'Seek Machine Reward',
        'short_code' => 'SEEK-MACHINE',
        'details' => 'Keep existing criteria.',
    ]);
    $yaSpecialJob = RewardCategory::factory()->create([
        'reward_name' => 'YA Special Job Reward',
        'short_code' => 'YA-SPECIAL-JOB',
    ]);
    $seeder = app(RewardCategorySeeder::class);
    $seeder->run();
    $seeder->run();

    $this->artisan('rewards:prune-categories')->assertSuccessful();
    expect($unusedCategory->fresh()->trashed())->toBeFalse()
        ->and($categoryWithClaim->fresh()->status)->toBe(1);

    $this->artisan('rewards:prune-categories', ['--apply' => true])->assertSuccessful();

    expect(RewardCategory::query()->active()->count())->toBe(37)
        ->and(RewardCategory::withTrashed()->findOrFail($unusedCategory->id)->trashed())->toBeTrue()
        ->and($categoryWithClaim->fresh()->status)->toBe(0)
        ->and(Reward::withTrashed()->findOrFail($claim->id)->category_id)->toBe($categoryWithClaim->id)
        ->and($renamedCategory->fresh()->reward_name)->toBe('Seek Machine Customer Addition Reward')
        ->and($renamedCategory->fresh()->details)->toBe('Keep existing criteria.')
        ->and($yaSpecialJob->fresh()->reward_name)->toBe('YA- SPECIAL JOB REWARD');

    $this->assertDatabaseHas('reward_categories', [
        'reward_name' => 'Marketing Reward',
        'short_code' => 'MARKETING',
        'status' => 1,
    ]);
    $this->assertDatabaseHas('reward_categories', [
        'reward_name' => 'New Client Reward',
        'short_code' => 'NEW-CLIENT',
        'status' => 1,
    ]);
    foreach ([
        'FULFILLMENT' => 'Fulfillment Reward',
        'SPECIAL-JOB' => 'Special Job Reward',
        'DEMO-INSTALLATION' => 'Demo Reward Installation Reward',
        'COIN' => 'Coin Reward',
    ] as $shortCode => $rewardName) {
        $this->assertDatabaseHas('reward_categories', [
            'reward_name' => $rewardName,
            'short_code' => $shortCode,
            'status' => 1,
        ]);
    }
});

test('authenticated hr or admin users can view rewards page with summary metrics', function () {
    $user = createHrmsLoginUser('admin');
    $this->actingAs($user);

    $category = RewardCategory::factory()->create(['reward_name' => 'Spot Award', 'short_code' => 'SPOT']);

    Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 5000,
        'status' => 'pending',
    ]);

    Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 10000,
        'approval_amount' => 10000,
        'total_paid' => 10000,
        'status' => 'approved',
        'payment_status' => 'paid',
        'updated_at' => now(),
    ]);

    $response = $this->get(route('rewards.index'));
    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('rewards/index')
        ->has('summary')
        ->where('summary.total_claims', 2)
        ->where('summary.pending_count', 1)
        ->where('summary.paid_this_month', 10000)
    );
});

test('authenticated hr or admin users can view reward categories page', function () {
    $user = createHrmsLoginUser('hr');
    $this->actingAs($user);

    $response = $this->get(route('reward-categories.index'));
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('rewards/categories'));
});

test('reward categories paginate at the selected size and keep the search', function () {
    RewardCategory::factory()->count(26)->create(['reward_name' => 'Pagination Reward']);

    $this->actingAs(createHrmsLoginUser('hr'))
        ->get(route('reward-categories.index', ['search' => 'Pagination', 'per_page' => 25]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('rewards/categories')
            ->has('categories.data', 25)
            ->where('categories.per_page', 25)
            ->where('categories.total', 26)
            ->where('categories.next_page_url', route('reward-categories.index', [
                'search' => 'Pagination', 'per_page' => 25, 'page' => 2,
            ])));
});

test('admin can create a new reward category', function () {
    $user = createHrmsLoginUser('admin');
    $this->actingAs($user);

    $response = $this->post(route('reward-categories.store'), [
        'reward_name' => 'Innovation Champion',
        'short_code' => 'innov',
        'status' => 1,
        'details' => 'Awarded for breakthrough technical solutions.',
    ]);

    $response->assertRedirect(route('reward-categories.index'));

    $this->assertDatabaseHas('reward_categories', [
        'reward_name' => 'Innovation Champion',
        'short_code' => 'INNOV',
        'status' => 1,
    ]);
});

test('user can submit a reward claim and sequential claim number is generated', function () {
    $user = createHrmsLoginUser('admin');
    $this->actingAs($user);

    $category = RewardCategory::factory()->create(['reward_name' => 'Star of the Month', 'short_code' => 'STAR']);

    $year = now()->year;

    $response = $this->post(route('rewards.store'), [
        'category_id' => $category->id,
        'amount' => 7500,
        'description' => 'Successfully delivered the Q3 core migration project ahead of schedule.',
    ]);

    $response->assertRedirect(route('rewards.index'));

    $this->assertDatabaseHas('rewards', [
        'category_id' => $category->id,
        'amount' => 7500,
        'status' => 'pending',
    ]);

    $reward = Reward::latest('id')->first();
    expect($reward->claim_no)->toMatch("/^REW-{$year}-\d{4}$/");

    // Check that initial pending status was recorded in reward_approval_statuses
    $this->assertDatabaseHas('reward_approval_statuses', [
        'reward_id' => $reward->id,
        'status' => 'pending',
        'done_by' => $user->id,
    ]);
});

test('finance user can approve a pending claim and workflow status is tracked', function () {
    $finance = createHrmsLoginUser('finance');
    $this->actingAs($finance);

    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'status' => 'pending',
    ]);

    $response = $this->post(route('rewards.update-status', $reward), [
        'status' => 'approved',
        'comments' => 'Approved by Director. Forwarded to Accounts for disbursement.',
    ]);

    $response->assertRedirect();

    expect($reward->fresh()->status)->toBe('approved');

    $this->assertDatabaseHas('reward_approval_statuses', [
        'reward_id' => $reward->id,
        'status' => 'approved',
        'done_by' => $finance->id,
        'comments' => 'Approved by Director. Forwarded to Accounts for disbursement.',
    ]);
});

test('finance user can mark an approved claim as paid', function () {
    $finance = createHrmsLoginUser('finance');
    $this->actingAs($finance);

    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'status' => 'approved',
    ]);

    $response = $this->post(route('rewards.update-status', $reward), [
        'status' => 'paid',
        'comments' => 'Payment processed via NEFT reference #123456.',
    ]);

    $response->assertRedirect();
    expect($reward->fresh()->status)->toBe('approved')
        ->and($reward->fresh()->payment_status)->toBe('paid');

    $this->assertDatabaseHas('reward_approval_statuses', [
        'reward_id' => $reward->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'done_by' => $finance->id,
    ]);
});

test('reward voucher shows approval statuses under the matching department signatures', function () {
    $hr = createHrmsLoginUser('hr');
    $finance = createHrmsLoginUser('finance');
    $this->actingAs(createHrmsLoginUser('admin'));

    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'status' => 'approved',
    ]);
    $reward->approvalStatuses()->createMany([
        [
            'done_by' => $hr->id,
            'done_on' => now()->subDay(),
            'comments' => 'Approved by HR.',
            'status' => 'approved',
            'currency' => 'AED',
        ],
        [
            'done_by' => $finance->id,
            'done_on' => now(),
            'comments' => 'Approved by Finance.',
            'status' => 'approved',
            'currency' => 'AED',
        ],
    ]);

    $response = $this->get(route('rewards.download-form', $reward));

    $response->assertOk()
        ->assertSee('data-approval-department="hr">Approved', false)
        ->assertSee('data-approval-department="finance">Approved', false)
        ->assertDontSee('data-approval-approver=', false);
});

test('admin approval appears under the HR and management signature only', function () {
    $admin = createHrmsLoginUser('admin');
    $this->actingAs($admin);

    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'status' => 'approved',
    ]);
    $reward->approvalStatuses()->create([
        'done_by' => $admin->id,
        'done_on' => now(),
        'comments' => 'Approved by HR/Management.',
        'status' => 'approved',
        'currency' => 'AED',
    ]);

    $response = $this->get(route('rewards.download-form', $reward));

    $response->assertOk()
        ->assertSee('data-approval-department="hr">Approved', false)
        ->assertDontSee('data-approval-department="finance"', false);
});

test('admin payment appears as paid under finance disbursement', function () {
    $admin = createHrmsLoginUser('admin');
    $this->actingAs($admin);

    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'status' => 'approved',
        'payment_status' => 'paid',
    ]);
    $reward->approvalStatuses()->createMany([
        [
            'done_by' => $admin->id,
            'done_on' => now()->subHour(),
            'comments' => 'Approved by HR/Management.',
            'status' => 'approved',
            'payment_status' => 'OTP',
            'currency' => 'AED',
        ],
        [
            'done_by' => $admin->id,
            'done_on' => now(),
            'comments' => 'Paid by HR/Management.',
            'status' => 'approved',
            'payment_status' => 'paid',
            'currency' => 'AED',
        ],
    ]);

    $response = $this->get(route('rewards.download-form', $reward));

    $response->assertOk()
        ->assertSee('data-approval-department="hr">Approved', false)
        ->assertSee('data-approval-department="finance">Paid', false)
        ->assertDontSee('data-approval-approver=', false);
});

test('admin can approve and mark claims as paid', function () {
    $admin = createHrmsLoginUser('admin');
    $this->actingAs($admin);

    $category = RewardCategory::factory()->create();

    foreach (['approved', 'paid'] as $status) {
        $reward = Reward::factory()->create([
            'category_id' => $category->id,
            'status' => 'pending',
        ]);

        $response = $this->post(route('rewards.update-status', $reward), [
            'status' => $status,
            'comments' => "Updated by Admin to {$status}.",
        ]);

        $response->assertRedirect();
        expect($reward->fresh()->status)->toBe('approved')
            ->and($reward->fresh()->payment_status)->toBe($status === 'paid' ? 'paid' : 'OTP');
    }
});

test('hr users cannot approve or mark claims as paid', function () {
    $hr = createHrmsLoginUser('hr');
    $this->actingAs($hr);

    $category = RewardCategory::factory()->create();

    foreach (['approved', 'paid'] as $status) {
        $reward = Reward::factory()->create([
            'category_id' => $category->id,
            'status' => 'pending',
        ]);

        $response = $this->post(route('rewards.update-status', $reward), [
            'status' => $status,
            'comments' => "Updated by HR to {$status}.",
        ]);

        $response->assertForbidden();
        expect($reward->fresh()->status)->toBe('pending');
    }
});

test('rejecting a claim requires comments', function () {
    $admin = createHrmsLoginUser('admin');
    $this->actingAs($admin);

    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'status' => 'pending',
    ]);

    $response = $this->post(route('rewards.update-status', $reward), [
        'status' => 'rejected',
        'comments' => '',
    ]);

    $response->assertSessionHasErrors('comments');
    expect($reward->fresh()->status)->toBe('pending');
});

test('user can download or print claim form voucher', function () {
    $user = createHrmsLoginUser('admin');
    $this->actingAs($user);

    $category = RewardCategory::factory()->create(['reward_name' => 'Excellence Award', 'short_code' => 'EXC']);
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 15000,
        'currency' => 'AED',
        'status' => 'approved',
        'description' => 'Remarkable contribution to company revenue growth.',
    ]);
    $history = $reward->approvalStatuses()->create([
        'done_by' => $user->id,
        'done_on' => '2026-11-05 10:30:00',
        'status' => 'approved',
        'currency' => 'AED',
    ]);

    $response = $this->get(route('rewards.download-form', $reward));
    $response->assertOk();
    $response->assertSeeText($reward->claim_no);
    $response->assertSeeText('Excellence Award');
    $response->assertSeeText('AED 15,000.00');
    $response->assertDontSee('$15,000.00');
    $response->assertSee('data-local-time="'.$history->done_on->toISOString().'"', false);
});

test('rewards list can be filtered by status, category, and date', function () {
    $user = createHrmsLoginUser('admin');
    $this->actingAs($user);

    $categoryA = RewardCategory::factory()->create(['reward_name' => 'Alpha Reward', 'short_code' => 'ALP']);
    $categoryB = RewardCategory::factory()->create(['reward_name' => 'Beta Reward', 'short_code' => 'BET']);

    Reward::factory()->create([
        'category_id' => $categoryA->id,
        'status' => 'pending',
        'submitted_date' => now()->toDateString(),
    ]);

    Reward::factory()->create([
        'category_id' => $categoryB->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'submitted_date' => now()->subMonths(2)->toDateString(),
    ]);

    $responseStatus = $this->get(route('rewards.index', ['status' => 'pending']));
    $responseStatus->assertOk()
        ->assertInertia(fn ($page) => $page->where('rewards.data.0.submitted_date', now()->toDateString()));

    $responseCat = $this->get(route('rewards.index', ['category_id' => $categoryA->id]));
    $responseCat->assertOk();

    $responseDate = $this->get(route('rewards.index', ['date_filter' => 'today']));
    $responseDate->assertOk();
});

test('rewards can be filtered by an inclusive date range while paging', function () {
    $category = RewardCategory::factory()->create();
    Reward::factory()->count(25)->create([
        'category_id' => $category->id,
        'submitted_date' => '2026-08-12',
    ]);
    foreach (['2026-08-13 23:59:59', '2026-08-14', '2026-08-11'] as $date) {
        Reward::factory()->create(['category_id' => $category->id, 'submitted_date' => $date]);
    }

    $filters = ['date_from' => '2026-08-12', 'date_to' => '2026-08-13', 'per_page' => 25];

    $this->actingAs(createHrmsLoginUser('admin'))
        ->get(route('rewards.index', $filters))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('rewards.data', 25)
            ->where('rewards.total', 26)
            ->where('rewards.per_page', 25)
            ->where('rewards.next_page_url', route('rewards.index', [...$filters, 'page' => 2])));

    $this->get(route('rewards.index', ['date_from' => '2026-08-13', 'date_to' => '2026-08-12']))
        ->assertSessionHasErrors('date_to');
});

test('reward totals filter by employee and keep currencies separate', function () {
    $employeeUser = createHrmsLoginUser('admin');
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => 'EMP-'.uniqid(),
        'designation' => 'Technician',
        'division' => 'Service',
        'status' => 0,
    ]);
    $category = RewardCategory::factory()->create();
    $paid = [
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'amount' => 20,
        'currency' => 'AED',
    ];
    Reward::factory()->create($paid);
    Reward::factory()->create(array_replace($paid, ['currency' => 'USD']));
    Reward::factory()->create(array_replace($paid, ['status' => 'pending', 'payment_status' => 'not_applicable']));
    Reward::factory()->create(array_replace($paid, ['submitted_by' => $employee->id + 1]));

    $this->actingAs(createHrmsLoginUser('hr'));
    $filters = ['employee_id' => $employee->id, 'status' => 'paid'];

    $this->get(route('rewards.index', $filters))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('rewards.total', 2)
            ->where('statusTotals.0.status', 'pending')
            ->where('statusTotals.0.count', 1)
            ->where('statusTotals.1.status', 'approved')
            ->where('statusTotals.1.count', 3)
            ->where('statusTotals.1.amounts', [
                ['currency' => 'AED', 'amount' => '40.00'],
                ['currency' => 'USD', 'amount' => '20.00'],
            ]));

    $response = $this->get(route('rewards.export', $filters))->assertOk();
    expect(readXlsxContents($response->getContent()))->toHaveCount(3);
});

test('hr or finance user can add an existing approved reward for an employee via web', function () {
    $hrUser = createHrmsLoginUser('hr');
    $this->actingAs($hrUser);

    $employeeUser = createHrmsLoginUser('admin');
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => 'EMP-'.uniqid(),
        'designation' => 'Senior Developer',
        'division' => 'Corporate',
        'status' => 1,
    ]);

    $category = RewardCategory::factory()->create(['reward_name' => 'Annual Performance', 'short_code' => 'PERF']);

    $pastDate = '2025-12-15';
    $response = $this->post(route('rewards.store'), [
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'amount' => 12000,
        'currency' => 'AED',
        'status' => 'approved',
        'submitted_date' => $pastDate,
        'comments' => 'Annual recognition awarded at townhall.',
        'description' => 'Exemplary project delivery and mentoring across teams.',
    ]);

    $response->assertRedirect(route('rewards.index'));

    $this->assertDatabaseHas('rewards', [
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'amount' => 12000,
        'currency' => 'AED',
        'status' => 'approved',
    ]);

    $reward = Reward::latest('id')->first();
    expect($reward->submitted_date->format('Y-m-d'))->toBe($pastDate);

    $this->assertDatabaseHas('reward_approval_statuses', [
        'reward_id' => $reward->id,
        'status' => 'approved',
        'done_by' => $hrUser->id,
        'comments' => 'Annual recognition awarded at townhall.',
    ]);
});

test('finance user can directly record an existing paid reward for an employee', function () {
    $financeUser = createHrmsLoginUser('finance');
    $this->actingAs($financeUser);

    $employeeUser = createHrmsLoginUser('admin');
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => 'EMP-'.uniqid(),
        'designation' => 'Sales Executive',
        'division' => 'Sales',
        'status' => 1,
    ]);

    $category = RewardCategory::factory()->create(['reward_name' => 'Sales Milestone', 'short_code' => 'SALE']);

    $response = $this->post(route('rewards.store'), [
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'amount' => 5000,
        'currency' => 'AED',
        'status' => 'paid',
        'comments' => 'Paid via payroll bank transfer.',
        'description' => 'Achieved 150% of annual quota.',
    ]);

    $response->assertRedirect(route('rewards.index'));

    $reward = Reward::latest('id')->first();
    expect($reward->status)->toBe('approved')
        ->and($reward->payment_status)->toBe('paid');

    $this->assertDatabaseHas('reward_approval_statuses', [
        'reward_id' => $reward->id,
        'status' => 'approved',
        'payment_status' => 'paid',
        'done_by' => $financeUser->id,
        'comments' => 'Paid via payroll bank transfer.',
    ]);
});

test('hr user can download bulk import csv and excel template via web', function () {
    $hrUser = createHrmsLoginUser('hr');
    $this->actingAs($hrUser);

    // Default or explicit excel format
    $responseExcel = $this->get(route('rewards.template', ['format' => 'excel']));
    $responseExcel->assertOk()
        ->assertHeader('Content-Type', Xlsx::MIME_TYPE);
    $rows = readXlsxContents($responseExcel->getContent());
    expect($rows[0]['cells'])->toBe([
        'EMP ID', 'NAME', 'MONTH', 'TYPE/CATEGORY', 'AMOUNT', 'PENDING DUES (IF ANY)', 'DEDUCTION TYPE', 'DEDUCTION AMOUNT', 'STATUS',
    ])->and(array_map(fn (array $row): string => $row['cells'][6], array_slice($rows, 1)))->toBe([
        'LRF', 'GIRAF RENT', 'EXTRA TELEPHONE CHARGE', 'LOAN AMOUNT',
    ]);

    // CSV format
    $responseCsv = $this->get(route('rewards.template', ['format' => 'csv']));
    $responseCsv->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($responseCsv->getContent())->toContain('employee_identifier,category,amount,currency,award_date,status,description,comments');
});

test('rewards search matches claim numbers and employee names across databases', function () {
    $employeeUser = createHrmsLoginUser('admin', ['name' => 'Reward Search Employee']);
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => 'EMP-'.uniqid(),
        'designation' => 'Technician',
        'division' => 'Service',
        'status' => 1,
    ]);
    $reward = Reward::factory()->create([
        'submitted_by' => $employee->id,
        'claim_no' => 'REW-54544',
    ]);
    Reward::factory()->create(['claim_no' => 'REW-12345']);

    $this->actingAs(createHrmsLoginUser('hr'));

    foreach (['54544', 'Reward Search Employee'] as $search) {
        $this->get(route('rewards.index', ['search' => $search]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rewards.data', 1)
                ->where('rewards.data.0.id', $reward->id));
    }

    $response = $this->get(route('rewards.export', ['search' => 'Reward Search Employee']))
        ->assertOk();
    $rows = readXlsxContents($response->getContent());
    expect($rows)->toHaveCount(2)
        ->and($rows[1]['cells'][1])->toBe($employeeUser->name);
});

test('hr user can export rewards as excel with payroll style columns', function () {
    $hrUser = createHrmsLoginUser('hr');
    $this->actingAs($hrUser);

    $employeeUser = createHrmsLoginUser('admin');
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => 'EMP-'.uniqid(),
        'designation' => 'Technician',
        'division' => 'Service',
        'status' => 1,
    ]);
    $category = RewardCategory::factory()->create(['reward_name' => 'Spot Award', 'short_code' => 'SPOT']);
    Reward::factory()->create([
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'amount' => 1500,
        'status' => 'approved',
        'submitted_date' => '2026-11-05',
    ]);

    $response = $this->get(route('rewards.export'));
    $response->assertOk()
        ->assertHeader('Content-Type', Xlsx::MIME_TYPE);

    $rows = readXlsxContents($response->getContent());
    expect($rows[0]['cells'])->toBe([
        'EMP ID', 'NAME', 'MONTH', 'TYPE/CATEGORY', 'AMOUNT', 'PENDING DUES (IF ANY)', 'DEDUCTION TYPE', 'DEDUCTION AMOUNT', 'STATUS',
    ])->and($rows[1]['cells'])->toBe([
        (string) $employee->id, $employeeUser->name, 'November 2026', 'Spot Award', '1500', '', '', '', 'Approved',
    ]);
});

test('hr user can upload the rewards excel template and skip employees outside the organisation', function () {
    $hrUser = createHrmsLoginUser('hr');
    $this->actingAs($hrUser);

    $organisation = Organisation::query()->create(['org_name' => 'Rewards', 'short_name' => 'REW', 'status' => 1]);
    $outsideOrganisation = Organisation::query()->create(['org_name' => 'Outside Rewards', 'short_name' => 'OREW', 'status' => 1]);
    $employeeUser = createHrmsLoginUser('admin');
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'organisation_id' => $organisation->id,
        'emp_num' => 'EMP-'.uniqid(),
        'designation' => 'Technician',
        'division' => 'Operations',
        'status' => 1,
    ]);
    $category = RewardCategory::factory()->create(['reward_name' => 'Excel Test Reward']);
    $outsideEmployee = Employee::query()->create([
        'user_id' => createHrmsLoginUser('admin')->id,
        'organisation_id' => $outsideOrganisation->id,
        'emp_num' => 'OUT-'.uniqid(),
        'designation' => 'Technician',
        'division' => 'Operations',
        'status' => 1,
    ]);
    $workbook = Xlsx::write('Rewards', [
        ['EMP ID', 'NAME', 'MONTH', 'TYPE/CATEGORY', 'AMOUNT', 'PENDING DUES (IF ANY)', 'DEDUCTION TYPE', 'DEDUCTION AMOUNT', 'STATUS'],
        [(string) $employee->id, $employeeUser->name, '2026-11', $category->reward_name, '100', '', '', '', 'pending'],
        ['', '', '', '', '', '', 'LRF', '', ''],
        [(string) $outsideEmployee->id, '', '2026-11', $category->reward_name, '200', '', '', '', 'pending'],
    ]);

    $response = $this->post(route('rewards.bulk-import'), [
        'organisation_id' => $organisation->id,
        'file' => UploadedFile::fake()->createWithContent('rewards.xlsx', $workbook),
    ]);

    $response->assertRedirect(route('rewards.index'))->assertSessionHas('warning',
        "Imported 1 records, but 1 failed. First error: Row 4: Employee '{$outsideEmployee->id}' not found in the selected organisation.")
        ->assertSessionHas('reward_import_result', [
            'importedCount' => 1,
            'errors' => ["Row 4: Employee '{$outsideEmployee->id}' not found in the selected organisation."],
        ]);
    $this->assertDatabaseMissing('rewards', ['submitted_by' => $outsideEmployee->id]);
    $this->assertDatabaseHas('rewards', [
        'submitted_by' => $employee->id,
        'category_id' => $category->id,
        'amount' => 100,
        'status' => 'pending',
    ]);
});

test('finance can import a monthly rewards workbook without changing its layout', function () {
    $organisation = Organisation::query()->create(['org_name' => 'Monthly Rewards', 'short_name' => 'MREW', 'status' => 1]);
    $employee = Employee::query()->create([
        'user_id' => createHrmsLoginUser('admin')->id,
        'organisation_id' => $organisation->id,
        'emp_num' => 'MONTH-'.uniqid(),
        'designation' => 'Technician',
        'division' => 'Operations',
        'status' => 1,
    ]);
    $category = RewardCategory::factory()->create(['reward_name' => 'G.O.A.T', 'short_code' => 'GOAT']);
    $workbook = Xlsx::write('Rewards', [
        ['employee_identifier', 'NAME', 'category', 'amount', 'currency', 'award_date', 'status', 'description', 'comments'],
        [$employee->emp_num, 'Ignored Name', 'GOAT REWARD', '650', 'AED', 'SEPT', 'PAID', '', ''],
    ]);
    $payload = ['organisation_id' => $organisation->id, 'file' => UploadedFile::fake()->createWithContent('monthly.xlsx', $workbook)];

    $this->actingAs(createHrmsLoginUser('finance'))->post(route('rewards.bulk-import'), $payload)
        ->assertSessionHasErrors('file');
    expect(Reward::query()->count())->toBe(0);

    $this->post(route('rewards.bulk-import'), [...$payload, 'award_year' => now()->year])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('rewards', [
        'submitted_by' => $employee->id,
        'category_id' => $category->id,
        'submitted_date' => now()->year.'-09-01',
        'status' => 'approved',
        'payment_status' => 'paid',
        'description' => 'Imported reward: GOAT REWARD',
    ]);
});

test('excel rewards import rejects unsupported deductions without creating rewards', function () {
    $hrUser = createHrmsLoginUser('hr');
    $this->actingAs($hrUser);
    $organisation = Organisation::query()->create(['org_name' => 'Rewards', 'short_name' => 'REW', 'status' => 1]);

    $workbook = Xlsx::write('Rewards', [
        ['EMP ID', 'NAME', 'MONTH', 'TYPE/CATEGORY', 'AMOUNT', 'PENDING DUES (IF ANY)', 'DEDUCTION TYPE', 'DEDUCTION AMOUNT', 'STATUS'],
        ['1', '', '2026-11', 'Example', '100', '', 'LRF', '25', 'pending'],
    ]);

    $response = $this->post(route('rewards.bulk-import'), [
        'organisation_id' => $organisation->id,
        'file' => UploadedFile::fake()->createWithContent('rewards.xlsx', $workbook),
    ]);

    $response->assertRedirect(route('rewards.index'))
        ->assertSessionHas('error', 'Row 2: Pending dues and deductions are not supported for rewards; leave these columns empty.');
    expect(Reward::query()->count())->toBe(0);
});

test('hr user can bulk import rewards via csv file upload on web', function () {
    $hrUser = createHrmsLoginUser('hr');
    $this->actingAs($hrUser);

    $organisation = Organisation::query()->create(['org_name' => 'Rewards', 'short_name' => 'REW', 'status' => 1]);
    $employeeUser = createHrmsLoginUser('admin');
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'organisation_id' => $organisation->id,
        'emp_num' => 'EMP-'.uniqid(),
        'designation' => 'Support Engineer',
        'division' => 'Operations',
        'status' => 1,
    ]);

    $category = RewardCategory::factory()->create([
        'reward_name' => 'Quarterly Hero',
        'status' => 1,
    ]);

    $csvContent = "employee_identifier,category,amount,currency,award_date,status,description,comments\n"
        ."{$employee->emp_num},Quarterly Hero,1800,AED,2026-11-01,approved,Resolved 500 tickets with 99% CSAT,Quarterly review\n";

    $file = UploadedFile::fake()->createWithContent('rewards_batch.csv', $csvContent);

    $response = $this->post(route('rewards.bulk-import'), [
        'organisation_id' => $organisation->id,
        'file' => $file,
    ]);

    $response->assertRedirect(route('rewards.index'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('rewards', [
        'submitted_by' => $employee->id,
        'amount' => 1800,
        'status' => 'approved',
        'description' => 'Resolved 500 tickets with 99% CSAT',
    ]);
});

test('reward import rejects an inactive organisation', function () {
    $inactiveOrg = Organisation::query()->create([
        'org_name' => 'Inactive Rewards', 'short_name' => 'IREW', 'status' => 0,
    ]);

    $this->actingAs(createHrmsLoginUser('hr'))->from(route('rewards.index'))
        ->post(route('rewards.bulk-import'), [
            'organisation_id' => $inactiveOrg->id,
            'file' => UploadedFile::fake()->create('rewards.csv'),
        ])
        ->assertRedirect(route('rewards.index'))
        ->assertSessionHasErrors('organisation_id');

    expect(Reward::query()->count())->toBe(0);
});

test('reward import auto-detects employees across organisations when organisation_id is omitted', function () {
    $orgA = Organisation::query()->create(['org_name' => 'Org A', 'short_name' => 'OA', 'status' => 1]);
    $orgB = Organisation::query()->create(['org_name' => 'Org B', 'short_name' => 'OB', 'status' => 1]);
    $empA = Employee::query()->create([
        'user_id' => createHrmsLoginUser('admin', ['email' => 'a-'.uniqid().'@example.test'])->id,
        'organisation_id' => $orgA->id,
        'emp_num' => 'AUTO-A-'.uniqid(),
        'designation' => 'Staff',
        'division' => 'Sales',
        'status' => 1,
    ]);
    $empB = Employee::query()->create([
        'user_id' => createHrmsLoginUser('admin', ['email' => 'b-'.uniqid().'@example.test'])->id,
        'organisation_id' => $orgB->id,
        'emp_num' => 'AUTO-B-'.uniqid(),
        'designation' => 'Staff',
        'division' => 'Sales',
        'status' => 1,
    ]);
    $category = RewardCategory::factory()->create();

    $xlsx = Xlsx::write('Reward_Import_Template', [
        ['EMP ID', 'NAME', 'MONTH', 'TYPE/CATEGORY', 'AMOUNT', 'PENDING DUES (IF ANY)', 'DEDUCTION TYPE', 'DEDUCTION AMOUNT', 'STATUS'],
        [$empA->emp_num, 'Emp A', 'JANUARY', $category->reward_name, '100', '', '', '', 'approved'],
        [$empB->emp_num, 'Emp B', 'FEBRUARY', $category->reward_name, '200', '', '', '', 'approved'],
    ]);

    $this->actingAs(createHrmsLoginUser('hr', ['email' => 'hr-'.uniqid().'@example.test']))
        ->post(route('rewards.bulk-import'), [
            'award_year' => 2026,
            'file' => UploadedFile::fake()->createWithContent('mixed_rewards.xlsx', $xlsx),
        ])
        ->assertSessionHas('success', 'Successfully imported all 2 employee rewards.');

    expect(Reward::query()->where('submitted_by', $empA->id)->exists())->toBeTrue()
        ->and(Reward::query()->where('submitted_by', $empB->id)->exists())->toBeTrue();
});

test('csv reward import scopes both employee numbers and email addresses', function () {
    $organisation = Organisation::query()->create(['org_name' => 'Rewards', 'short_name' => 'REW', 'status' => 1]);
    $otherOrganisation = Organisation::query()->create(['org_name' => 'Outside Rewards', 'short_name' => 'OREW', 'status' => 1]);
    $outsideUser = createHrmsLoginUser('admin');
    $outsideEmployee = Employee::query()->create([
        'user_id' => $outsideUser->id,
        'organisation_id' => $otherOrganisation->id,
        'emp_num' => 'OUT-'.uniqid(),
        'designation' => 'Technician',
        'division' => 'Operations',
        'status' => 1,
    ]);
    $employee = Employee::query()->create([
        'user_id' => createHrmsLoginUser('admin')->id,
        'organisation_id' => $organisation->id,
        'emp_num' => $outsideUser->email,
        'designation' => 'Technician',
        'division' => 'Operations',
        'status' => 1,
    ]);
    $category = RewardCategory::factory()->create();
    $csv = "employee_identifier,category,amount,description,employee_id\n"
        ."{$outsideUser->email},{$category->id},100,In scope,{$outsideEmployee->id}\n"
        ."{$outsideEmployee->emp_num},{$category->id},200,Out of scope,{$employee->id}\n";

    $this->actingAs(createHrmsLoginUser('hr'))->post(route('rewards.bulk-import'), [
        'organisation_id' => $organisation->id,
        'file' => UploadedFile::fake()->createWithContent('rewards.csv', $csv),
    ])->assertSessionHas('reward_import_result', [
        'importedCount' => 1,
        'errors' => ["Row 3: Employee '{$outsideEmployee->emp_num}' not found in the selected organisation."],
    ]);

    expect(Reward::query()->sole()->submitted_by)->toBe($employee->id);
});

test('hr user can edit a reward claim and log amount changes in approval status history', function () {
    $hrUser = createHrmsLoginUser('hr');
    $category = RewardCategory::factory()->create();
    $employee = Employee::query()->create([
        'user_id' => createHrmsLoginUser('admin')->id,
        'emp_num' => 'REW-EDIT-'.uniqid(),
        'designation' => 'Engineer',
        'division' => 'Sales',
        'status' => 1,
    ]);

    $reward = Reward::query()->create([
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'claim_no' => 'REW-2026-9901',
        'description' => 'Initial reward note',
        'amount' => 500,
        'currency' => 'AED',
        'submitted_date' => '2026-10-15',
        'status' => 'approved',
    ]);

    $this->actingAs($hrUser)
        ->patch(route('rewards.update', $reward), [
            'category_id' => $category->id,
            'submitted_by' => $employee->id,
            'amount' => 750,
            'currency' => 'AED',
            'description' => 'Updated reward note',
            'submitted_date' => '2026-10-15',
            'comments' => 'Previous amount: AED 500 -> New amount: AED 750',
        ])
        ->assertRedirect(route('rewards.index'));

    $reward->refresh();
    expect((float) $reward->amount)->toBe(500.0)
        ->and((float) $reward->approval_amount)->toBe(750.0)
        ->and($reward->description)->toBe('Updated reward note')
        ->and($reward->status)->toBe('approved');

    $history = $reward->approvalStatuses()->latest('id')->first();
    expect($history)->not->toBeNull()
        ->and($history->done_by)->toBe($hrUser->id)
        ->and($history->status)->toBe('approved')
        ->and($history->comments)->toBe('Previous amount: AED 500 -> New amount: AED 750');
});

test('non-privileged employee cannot edit a reward claim', function () {
    $employeeUser = User::factory()->create();
    $category = RewardCategory::factory()->create();
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => 'REW-LOCK-'.uniqid(),
        'designation' => 'Engineer',
        'division' => 'Sales',
        'status' => 1,
    ]);
    $reward = Reward::query()->create([
        'category_id' => $category->id,
        'submitted_by' => $employee->id,
        'claim_no' => 'REW-2026-9902',
        'description' => 'Locked reward',
        'amount' => 300,
        'currency' => 'AED',
        'submitted_date' => '2026-10-15',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($employeeUser)
        ->patch(route('rewards.update', $reward), [
            'category_id' => $category->id,
            'amount' => 400,
            'currency' => 'AED',
            'description' => 'Attempted edit',
        ]);

    expect($response->status())->toBe(302)
        ->and((float) $reward->fresh()->amount)->toBe(300.0);
});

test('standard EMP ID rewards template accepts emp_num, month names with award year, GB+ alias, and APPROVED (EXISTING REWARD)', function () {
    $organisation = Organisation::query()->create(['org_name' => 'YM Rewards', 'short_name' => 'YMR', 'status' => 1]);
    $hr = createHrmsLoginUser('hr', ['email' => 'hr-'.uniqid().'@example.test']);
    $empNum = 'Y1214-'.uniqid();
    $employee = Employee::query()->create([
        'user_id' => createHrmsLoginUser('admin', ['email' => 'adm-'.uniqid().'@example.test'])->id,
        'organisation_id' => $organisation->id,
        'emp_num' => $empNum,
        'designation' => 'Manager',
        'division' => 'Sales',
        'status' => 1,
    ]);
    $category = RewardCategory::factory()->create([
        'reward_name' => 'GB +',
        'short_code' => 'GB-PLUS',
    ]);

    $xlsx = Xlsx::write('Reward_Import_Template', [
        ['EMP ID', 'NAME', 'MONTH', 'TYPE/CATEGORY', 'AMOUNT', 'PENDING DUES (IF ANY)', 'DEDUCTION TYPE', 'DEDUCTION AMOUNT', 'STATUS'],
        [$empNum, 'SHIKKU', 'JANUARY', 'GB+', '1050.00', '', '', '', 'APPROVED (EXISTING REWARD)'],
    ]);

    $this->actingAs($hr)
        ->post(route('rewards.bulk-import'), [
            'organisation_id' => $organisation->id,
            'award_year' => 2026,
            'file' => UploadedFile::fake()->createWithContent('rewards_client.xlsx', $xlsx),
        ])
        ->assertSessionHas('success', 'Successfully imported all 1 employee rewards.');

    $reward = Reward::query()->sole();
    expect($reward->submitted_by)->toBe($employee->id)
        ->and($reward->category_id)->toBe($category->id)
        ->and((float) $reward->amount)->toBe(1050.0)
        ->and($reward->status)->toBe('approved')
        ->and($reward->submitted_date->toDateString())->toBe('2026-01-01');
});

test('partial approval keeps claim amount untouched and partial payments accumulate total paid until remaining payable reaches zero', function () {
    $finance = createHrmsLoginUser('finance');
    $this->actingAs($finance);

    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 1000,
        'currency' => 'AED',
        'status' => 'pending',
    ]);

    // 1. Partial approval: 800 out of 1000
    $this->post(route('rewards.update-status', $reward), [
        'status' => 'approved',
        'approval_amount' => 800,
        'comments' => 'Approved 800 AED.',
    ])->assertRedirect();

    $reward->refresh();
    expect((float) $reward->amount)->toBe(1000.0)
        ->and((float) $reward->approval_amount)->toBe(800.0)
        ->and((float) $reward->remaining_payable)->toBe(800.0)
        ->and((float) $reward->total_paid)->toBe(0.0)
        ->and($reward->rejected_amount)->toBe(200.0)
        ->and($reward->status)->toBe('approved')
        ->and($reward->payment_status)->toBe('OTP');

    // 2. First partial payment: 500
    $this->post(route('rewards.update-status', $reward), [
        'status' => 'paid',
        'paid_amount' => 500,
        'comments' => 'First installment.',
    ])->assertRedirect();

    $reward->refresh();
    expect((float) $reward->total_paid)->toBe(500.0)
        ->and((float) $reward->remaining_payable)->toBe(300.0)
        ->and($reward->status)->toBe('approved')
        ->and($reward->payment_status)->toBe('OTP');

    // 3. Second partial payment: 300 (accumulates total_paid to 800, remaining_payable to 0 -> paid)
    $this->post(route('rewards.update-status', $reward), [
        'status' => 'paid',
        'paid_amount' => 300,
        'comments' => 'Final settlement.',
    ])->assertRedirect();

    $reward->refresh();
    expect((float) $reward->total_paid)->toBe(800.0)
        ->and((float) $reward->remaining_payable)->toBe(0.0)
        ->and($reward->status)->toBe('approved')
        ->and($reward->payment_status)->toBe('paid');
});

test('partial payment sets payment status to OTPAD when reward has deductions', function () {
    $finance = createHrmsLoginUser('finance');
    $this->actingAs($finance);

    $category = RewardCategory::factory()->create();
    $reward = Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 1000,
        'approval_amount' => 1000,
        'total_deduction' => 200,
        'total_paid' => 0,
        'remaining_payable' => 800,
        'currency' => 'AED',
        'status' => 'approved',
        'payment_status' => 'OTPAD',
    ]);

    $this->post(route('rewards.update-status', $reward), [
        'status' => 'paid',
        'paid_amount' => 500,
        'comments' => 'Partial payment after deduction.',
    ])->assertRedirect();

    $reward->refresh();
    expect((float) $reward->total_paid)->toBe(500.0)
        ->and((float) $reward->remaining_payable)->toBe(300.0)
        ->and($reward->status)->toBe('approved')
        ->and($reward->payment_status)->toBe('OTPAD');
});

test('rewards index listing totals include Total OTPAD remaining payable and respect non-status filters', function () {
    $hr = createHrmsLoginUser('hr');
    $this->actingAs($hr);

    $category = RewardCategory::factory()->create();
    $otherCategory = RewardCategory::factory()->create();
    Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 1000,
        'approval_amount' => 1000,
        'total_deduction' => 200,
        'total_paid' => 500,
        'remaining_payable' => 300,
        'currency' => 'AED',
        'status' => 'approved',
        'payment_status' => 'OTPAD',
    ]);
    Reward::factory()->create([
        'category_id' => $otherCategory->id,
        'amount' => 400,
        'approval_amount' => 400,
        'total_deduction' => 0,
        'total_paid' => 0,
        'remaining_payable' => 400,
        'currency' => 'AED',
        'status' => 'approved',
        'payment_status' => 'OTP',
    ]);

    $this->get(route('rewards.index', ['category_id' => $category->id, 'status' => 'paid']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('listingTotals', function ($totals): bool {
                $claim = collect($totals)->firstWhere('status', 'Total Claim');
                $otpad = collect($totals)->firstWhere('status', 'Total OTPAD');

                return $claim !== null
                    && $claim['count'] === 1
                    && $claim['amounts'] === [['currency' => 'AED', 'amount' => '1000.00']]
                    && $otpad !== null
                    && $otpad['count'] === 1
                    && $otpad['amounts'] === [['currency' => 'AED', 'amount' => '300.00']];
            })
        );
});
