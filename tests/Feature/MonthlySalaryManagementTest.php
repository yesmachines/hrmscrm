<?php

use App\Models\MonthlySalary;
use App\Models\MonthlySalaryHistory;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\MonthlySalaryBulkImportService;
use App\Support\Xlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

function createSalaryEmployee(SalesCrmUser $user, string $code): Employee
{
    $uniqueCode = $code.'-'.bin2hex(random_bytes(5));

    return Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'NUM-'.$uniqueCode,
        'employee_code' => $uniqueCode,
        'designation' => 'Engineer',
        'division' => 'Operations',
        'status' => 1,
    ]);
}

test('hr can create a monthly salary, net salary is required, and audit history is written', function () {
    $hr = createHrmsLoginUser('hr');
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-001');
    $code = '000'.random_int(10000000, 99999999);
    $employee->update(['emp_num' => $code]);
    $this->actingAs($hr);

    $this->post(route('salaries.store'), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '5000.00',
        'total_deductions' => '450.25',
        'currency' => 'AED',
    ])->assertSessionHasErrors('net_salary');

    $this->post(route('salaries.store'), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '5000.00',
        'total_deductions' => '450.25',
        'net_salary' => '9999.99',
        'currency' => 'AED',
        'remark' => 'Mismatched net with deductions',
    ])->assertSessionHasErrors('net_salary');

    $response = $this->post(route('salaries.store'), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '5000.00',
        'total_deductions' => '450.25',
        'net_salary' => '4549.75',
        'currency' => 'AED',
        'remark' => 'Monthly salary',
        'remark_visible_to_employee' => true,
        'status' => MonthlySalary::STATUS_ACTIVE,
    ]);

    $response->assertRedirect(route('salaries.pending', ['month' => '2026-12']));
    $salary = MonthlySalary::query()->sole();
    expect($salary->net_salary)->toBe('4549.75')
        ->and($salary->employee_id)->toBe($code)
        ->and($salary->employee->id)->toBe($employee->id)
        ->and($salary->status)->toBe(MonthlySalary::STATUS_DRAFT)
        ->and($salary->remark_visible_to_employee)->toBeTrue();
    $history = MonthlySalaryHistory::query()->sole();
    expect($history->action)->toBe('created')
        ->and($history->employee_id)->toBe($code)
        ->and($history->new_values['employee_id'])->toBe($code);

    $this->get(route('salaries.employee-history', ['employee' => $code]))
        ->assertInertia(fn ($page) => $page
            ->component('salaries/employee-history')
            ->where('employee', $code)
            ->has('salaries.data', 0));
});

test('finance and admin can choose the status for manually created salaries', function (string $role) {
    $actor = createHrmsLoginUser($role);
    $draftEmployee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-MANUAL-DRAFT');
    $activeEmployee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-MANUAL-ACTIVE');
    $this->actingAs($actor);

    $this->post(route('salaries.store'), [
        'employee_id' => $draftEmployee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '4000',
        'net_salary' => '4000',
        'status' => MonthlySalary::STATUS_DRAFT,
    ])->assertRedirect(route('salaries.pending', ['month' => '2026-12']));

    $draft = MonthlySalary::query()->where('employee_id', $draftEmployee->emp_num)->sole();
    $this->post(route('salaries.store'), [
        'employee_id' => $activeEmployee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '5000',
        'net_salary' => '5000',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertRedirect(route('salaries.records', ['month' => '2026-12']));

    $this->post(route('salaries.drafts.activate'), ['ids' => [$draft->id]])
        ->assertRedirect()
        ->assertSessionHas('success', '1 salary drafts activated.');

    expect(MonthlySalary::query()->where('employee_id', $draftEmployee->emp_num)->value('status'))
        ->toBe(MonthlySalary::STATUS_ACTIVE)
        ->and(MonthlySalary::query()->where('employee_id', $activeEmployee->emp_num)->value('status'))
        ->toBe(MonthlySalary::STATUS_ACTIVE);
})->with(['finance', 'admin']);

test('salary entry rejects deductions greater than gross salary', function () {
    $hr = createHrmsLoginUser('hr');
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-002');
    $this->actingAs($hr);

    $this->post(route('salaries.store'), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '1000',
        'total_deductions' => '1000.01',
        'net_salary' => '0',
    ])->assertSessionHasErrors('total_deductions');

    expect(MonthlySalary::query()->count())->toBe(0);
});

test('manual salary entry and edit save edited net salary when no deductions are given and validate math when deductions are given', function () {
    $finance = createHrmsLoginUser('finance');
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-MANUAL-NET');
    $this->actingAs($finance);

    $this->post(route('salaries.store'), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '5000.00',
        'total_deductions' => null,
        'net_salary' => '5500.00',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertSessionHasErrors('net_salary');

    $this->post(route('salaries.store'), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '5000.00',
        'total_deductions' => '500.00',
        'net_salary' => '4000.00',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertSessionHasErrors('net_salary');

    $this->post(route('salaries.store'), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '5000.00',
        'total_deductions' => null,
        'net_salary' => '3500.00',
        'remark' => 'Unpaid leave days',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertRedirect(route('salaries.records', ['month' => '2026-12']));

    $salary = MonthlySalary::query()->sole();
    expect($salary->gross_salary)->toBe('5000.00')
        ->and($salary->total_deductions)->toBe('0.00')
        ->and($salary->net_salary)->toBe('3500.00');

    $this->put(route('salaries.update', $salary), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '5000.00',
        'total_deductions' => null,
        'net_salary' => '3800.00',
        'remark' => 'Adjusted leave days',
    ])->assertRedirect(route('salaries.records', ['month' => '2026-12']));

    expect($salary->fresh()?->net_salary)->toBe('3800.00')
        ->and($salary->fresh()?->total_deductions)->toBe('0.00');
});

test('salary import preview rejects duplicate and unknown employees and confirms only valid rows', function () {
    $hr = createHrmsLoginUser('hr');
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-003');
    $employee->update(['employee_code' => null]);
    $duplicateEmployee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-003-DUPLICATE');
    $this->actingAs($hr);

    $csv = "emp_num,salary_month,gross_salary,net_salary,remark\n"
        ."{$employee->emp_num},2026-12,6000,5200,Imported salary\n"
        ."{$duplicateEmployee->emp_num},2026-12,6000,5200,Duplicate\n"
        ."{$duplicateEmployee->emp_num},2026-12,6000,5200,Duplicate again\n"
        ."UNKNOWN,2026-12,1000,900,Missing employee\n";
    $response = $this->post(route('salaries.import-preview'), [
        'month' => '2026-12',
        'currency' => 'usd',
        'file' => UploadedFile::fake()->createWithContent('salary.csv', $csv),
    ]);

    $response->assertRedirect();
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    $token = $query['import_token'] ?? null;
    expect($token)->toBeString();

    $this->get(route('salaries.index', ['month' => '2026-12', 'import_token' => $token]))
        ->assertInertia(fn ($page) => $page
            ->where('importToken', $token)
            ->where('importExpired', false)
            ->has('importPreview.valid_rows', 1)
            ->has('importPreview.invalid_rows', 3)
            ->where('importPreview.invalid_rows.0.employee_name', null));

    $this->post(route('salaries.import-confirm'), ['token' => $token])
        ->assertRedirect(route('salaries.pending', ['month' => '2026-12']));

    $salary = MonthlySalary::query()->sole();
    expect($salary->employee_id)->toBe($employee->emp_num)
        ->and($salary->currency)->toBe('USD')
        ->and($salary->gross_salary)->toBe('6000.00')
        ->and($salary->total_deductions)->toBe('0.00')
        ->and($salary->net_salary)->toBe('5200.00')
        ->and($salary->status)->toBe(MonthlySalary::STATUS_DRAFT)
        ->and($salary->import_batch_id)->toBeString();
    expect(MonthlySalaryHistory::query()->sole()->action)->toBe('imported');
    $this->get(route('salaries.changes', ['month' => '2026-12']))
        ->assertInertia(fn ($page) => $page
            ->component('salaries/changes')
            ->has('histories.data', 1)
            ->where('histories.data.0.actor_name', $hr->name)
            ->where('histories.data.0.action', 'imported')
            ->where('histories.data.0.employee_id', $employee->emp_num)
            ->where('histories.data.0.employee.user.name', $employee->user->name)
            ->missing('histories.data.0.new_values')
            ->missing('histories.data.0.old_values'));
});

test('an HR salary import stays draft as one batch and finance can activate the whole batch', function () {
    $hr = createHrmsLoginUser('hr');
    $firstEmployee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-BATCH-1');
    $secondEmployee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-BATCH-2');
    $this->actingAs($hr);
    $csv = "emp_num,salary_month,gross_salary,net_salary,remark\n"
        ."{$firstEmployee->emp_num},2026-12,5000,4500,First\n"
        ."{$secondEmployee->emp_num},2026-12,6000,5500,Second\n";
    $previewResponse = $this->post(route('salaries.import-preview'), [
        'month' => '2026-12',
        'currency' => 'AED',
        'file' => UploadedFile::fake()->createWithContent('salary-batch.csv', $csv),
    ]);
    parse_str((string) parse_url($previewResponse->headers->get('Location'), PHP_URL_QUERY), $query);
    $token = $query['import_token'] ?? null;
    expect($token)->toBeString();

    $this->post(route('salaries.import-confirm'), [
        'token' => $token,
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertRedirect(route('salaries.pending', ['month' => '2026-12']));

    $batchId = MonthlySalary::query()->where('employee_id', $firstEmployee->emp_num)->value('import_batch_id');
    expect($batchId)->toBeString()
        ->and(MonthlySalary::query()->where('import_batch_id', $batchId)->count())->toBe(2)
        ->and(MonthlySalary::query()->where('import_batch_id', $batchId)->where('status', MonthlySalary::STATUS_DRAFT)->count())->toBe(2);

    $this->get(route('salaries.pending', ['month' => '2026-12']))
        ->assertInertia(fn ($page) => $page
            ->component('salaries/pending')
            ->where('canApprove', false)
            ->where("batchCounts.{$batchId}", 2)
            ->has('salaries.data', 2));
    $this->post(route('salaries.import-batches.activate', ['batchId' => $batchId]))
        ->assertForbidden();

    $finance = createHrmsLoginUser('finance');
    $this->actingAs($finance)
        ->get(route('salaries.pending', ['month' => '2026-12']))
        ->assertInertia(fn ($page) => $page->where('canApprove', true));
    $this->post(route('salaries.import-batches.activate', ['batchId' => $batchId]))
        ->assertRedirect()
        ->assertSessionHas('success', '2 salary drafts from this import batch activated.');

    expect(MonthlySalary::query()->where('import_batch_id', $batchId)->where('status', MonthlySalary::STATUS_ACTIVE)->count())->toBe(2)
        ->and(MonthlySalaryHistory::query()->where('action', 'activated')->count())->toBe(2)
        ->and(MonthlySalaryHistory::query()->where('action', 'activated')->firstOrFail()->old_values['status'])->toBe(MonthlySalary::STATUS_DRAFT)
        ->and(MonthlySalaryHistory::query()->where('action', 'activated')->firstOrFail()->new_values['status'])->toBe(MonthlySalary::STATUS_ACTIVE);
});

test('excel import preserves employee details, imports deductions and rejects an existing salary', function () {
    $actor = createHrmsLoginUser('admin');
    $employee = createSalaryEmployee($actor, 'SAL-EXCEL');
    $employee->update(['emp_num' => '000'.random_int(10000000, 99999999), 'employee_code' => null]);
    $this->actingAs($actor);

    $templateResponse = $this->get(route('salaries.template', ['month' => '2026-12', 'format' => 'xlsx']))
        ->assertOk()
        ->assertHeader('Content-Type', Xlsx::MIME_TYPE)
        ->assertHeader('Content-Disposition', 'attachment; filename="monthly_salary_template.xlsx"');
    $template = $templateResponse->getContent();
    $rows = readXlsxContents((string) $template);

    expect($rows[0]['cells'] ?? [])
        ->toBe(['EMP ID', 'NAME', 'MONTH', 'GROSS SALARY', 'DEDUCTION TYPE', 'DEDUCTIONS', 'NET SALARY', 'REMARK'])
        ->and($rows[1]['cells'] ?? [])->toContain('LOAN')
        ->and($rows[1]['cells'] ?? [])->not->toContain('STATUS');

    $xlsx = Xlsx::write('Salary_Import_Template', [
        $rows[0]['cells'],
        [$employee->emp_num, 'Sample Employee', '2026-12', '5000.00', 'LOAN', '500.00', '4500.00', 'Sample monthly salary'],
    ]);
    $file = UploadedFile::fake()->createWithContent('salary.xlsx', $xlsx);

    $preview = app(MonthlySalaryBulkImportService::class)->preview($file, '2026-12', 'AED');

    expect($preview['valid_rows'])->toHaveCount(1)
        ->and($preview['valid_rows'][0]['gross_salary'])->toBe(5000.0)
        ->and($preview['valid_rows'][0]['net_salary'])->toBe(4500.0)
        ->and($preview['valid_rows'][0]['deduction_type'])->toBe('LOAN')
        ->and($preview['valid_rows'][0]['total_deductions'])->toBe(500.0);

    $previewResponse = $this->post(route('salaries.import-preview'), [
        'month' => '2026-12',
        'currency' => 'AED',
        'file' => $file,
    ]);
    $previewResponse->assertSessionHasNoErrors();
    parse_str((string) parse_url((string) $previewResponse->headers->get('Location'), PHP_URL_QUERY), $query);

    $this->post(route('salaries.import-confirm'), [
        'token' => $query['import_token'],
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertSessionHasNoErrors();

    $salary = MonthlySalary::query()->sole();
    expect($salary->employee_id)->toBe($employee->emp_num)
        ->and($salary->employee->id)->toBe($employee->id)
        ->and($salary->deduction_type)->toBe('LOAN');

    $duplicate = app(MonthlySalaryBulkImportService::class)->preview($file, '2026-12', 'AED');
    expect($duplicate['valid_rows'])->toBeEmpty()
        ->and($duplicate['invalid_rows'][0]['error'])->toContain('already exists');
});

test('finance can import client salary columns and select the imported salary status', function () {
    $finance = createHrmsLoginUser('finance');
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-CLIENT-TEMPLATE');
    $invalidEmployee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-INVALID-DEDUCTION');
    $this->actingAs($finance);

    $csv = "EMP ID,NAME,MONTH,GROSS SALARY (AED),DEDUCTION TYPE,DEDUCTIONS (AED),NET SALARY (AED)\n"
        ."{$employee->emp_num},{$employee->user->name},2026-12,5000,LOAN,500,4500\n"
        ."{$invalidEmployee->emp_num},{$invalidEmployee->user->name},2026-12,5000,OTHER,500,4500\n";
    $previewResponse = $this->post(route('salaries.import-preview'), [
        'month' => '2026-12',
        'currency' => 'AED',
        'file' => UploadedFile::fake()->createWithContent('client-salary.csv', $csv),
    ]);
    parse_str((string) parse_url($previewResponse->headers->get('Location'), PHP_URL_QUERY), $query);
    $token = $query['import_token'] ?? null;
    expect($token)->toBeString();

    $this->get(route('salaries.index', ['month' => '2026-12', 'import_token' => $token]))
        ->assertInertia(fn ($page) => $page
            ->where('canManageSalaryStatus', true)
            ->where('importPreview.valid_rows.0.deduction_type', 'LOAN')
            ->where('importPreview.valid_rows.0.total_deductions', 500)
            ->where('importPreview.invalid_rows.0.row', 3)
            ->where('importPreview.invalid_rows.0.employee_name', $invalidEmployee->user->name)
            ->where('importPreview.invalid_rows.0.error', 'Deduction type must be one of: LOAN, SHORTAGE HOURS.')
            ->has('importPreview.valid_rows', 1)
            ->has('importPreview.invalid_rows', 1));

    $this->post(route('salaries.import-confirm'), [
        'token' => $token,
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertRedirect(route('salaries.index', ['month' => '2026-12']));

    $salary = MonthlySalary::query()->sole();
    expect($salary->status)->toBe(MonthlySalary::STATUS_ACTIVE)
        ->and($salary->deduction_type)->toBe('LOAN')
        ->and($salary->total_deductions)->toBe('500.00')
        ->and($salary->net_salary)->toBe('4500.00');
});

test('hr can review and copy selected previous month salaries', function () {
    $hr = createHrmsLoginUser('hr');
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-COPY');
    $this->actingAs($hr);
    MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 7000,
        'total_deductions' => 800,
        'net_salary' => 6200,
        'salary_month' => '2026-11-01',
    ]);

    $this->getJson(route('salaries.copy-preview', ['month' => '2026-12']))
        ->assertOk()
        ->assertJsonPath('records.0.employee_id', $employee->emp_num)
        ->assertJsonPath('records.0.net_salary', '6200.00');
    $this->post(route('salaries.copy-confirm'), [
        'month' => '2026-12',
        'employee_ids' => [$employee->emp_num],
    ])->assertRedirect(route('salaries.pending', ['month' => '2026-12']));

    expect(MonthlySalary::query()->whereDate('salary_month', '2026-12-01')->sole()->net_salary)->toBe('6200.00')
        ->and(MonthlySalary::query()->whereDate('salary_month', '2026-12-01')->sole()->status)->toBe(MonthlySalary::STATUS_DRAFT)
        ->and(MonthlySalaryHistory::query()->where('action', 'copied')->sole()->action)->toBe('copied');
});

test('copying the previous month skips inactive employees instead of failing', function () {
    $this->actingAs(createHrmsLoginUser('hr'));
    $active = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-ACT');
    $inactive = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-INACT');
    $inactive->update(['status' => 0]);
    foreach ([$active, $inactive] as $employee) {
        MonthlySalary::query()->create([
            'employee_id' => $employee->emp_num,
            'gross_salary' => 3000,
            'total_deductions' => 0,
            'net_salary' => 3000,
            'salary_month' => '2026-11-01',
        ]);
    }

    $this->getJson(route('salaries.copy-preview', ['month' => '2026-12']))
        ->assertOk()
        ->assertJsonCount(1, 'records');
    $this->post(route('salaries.copy-confirm'), [
        'month' => '2026-12',
        'employee_ids' => [$active->emp_num, $inactive->emp_num],
    ])->assertRedirect(route('salaries.pending', ['month' => '2026-12']))
        ->assertSessionHas('success', '1 salary records copied. 1 skipped (inactive, missing, or already entered).');

    expect(MonthlySalary::query()->whereDate('salary_month', '2026-12-01')->count())->toBe(1);
});

test('salary records filter by selected employee, employee number and month', function () {
    $this->actingAs(createHrmsLoginUser('hr'));
    $target = createSalaryEmployee(createHrmsLoginUser('admin', ['name' => 'Zebulon Quartz']), 'SAL-SRCH');
    $other = createSalaryEmployee(createHrmsLoginUser('admin', ['name' => 'Other Person']), 'SAL-OTHER');
    foreach ([[$target, '2026-12-01'], [$target, '2026-11-01'], [$other, '2026-12-01']] as [$employee, $salaryMonth]) {
        MonthlySalary::query()->create([
            'employee_id' => $employee->emp_num,
            'gross_salary' => 3000,
            'total_deductions' => 0,
            'net_salary' => 3000,
            'salary_month' => $salaryMonth,
        ]);
    }

    foreach (['employee', 'code'] as $filter) {
        $this->get(route('salaries.records', ['month' => '2026-12', $filter => $target->emp_num]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('salaries/records')
                ->where("filters.{$filter}", $target->emp_num)
                ->has('salaries.data', 1)
                ->where('salaries.data.0.employee_id', $target->emp_num)
                ->where('salaries.data.0.salary_month', '2026-12-01'));
    }
    $this->get(route('salaries.records', ['month' => '2026-12', 'employee' => $target->emp_num, 'code' => $other->emp_num]))
        ->assertInertia(fn ($page) => $page->has('salaries.data', 0));
    $this->get(route('salaries.employee-history', ['employee' => $target->emp_num]))
        ->assertInertia(fn ($page) => $page
            ->has('salaries.data', 2)
            ->where('salaries.data.0.salary_month', '2026-12-01')
            ->where('salaries.data.1.salary_month', '2026-11-01'));
});

test('manual edit works for inactive employees but new entries and imports still require active ones', function () {
    $this->actingAs(createHrmsLoginUser('hr'));
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-LEFT');
    $salary = MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 3000,
        'total_deductions' => 0,
        'net_salary' => 3000,
        'salary_month' => '2026-10-01',
    ]);
    $employee->update(['status' => 0]);

    $this->put(route('salaries.update', $salary), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-10',
        'gross_salary' => '3200',
        'total_deductions' => '300',
        'net_salary' => '2900',
    ])->assertRedirect(route('salaries.records', ['month' => '2026-10']));
    expect($salary->fresh()->net_salary)->toBe('2900.00');

    $this->post(route('salaries.store'), [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-11',
        'gross_salary' => '3000',
        'net_salary' => '3000',
    ])->assertSessionHasErrors('employee_id');

    $preview = app(MonthlySalaryBulkImportService::class)->preview(
        UploadedFile::fake()->createWithContent('s.csv', "emp_num,salary_month,gross_salary,net_salary,remark\n{$employee->emp_num},2026-11,3000,3000,\n"),
        '2026-11',
        'AED',
    );
    expect($preview['valid_rows'])->toBeEmpty()
        ->and($preview['invalid_rows'][0]['error'])->toContain('inactive');
});

test('adding a duplicate employee and month is rejected, but re-adding after removal creates a new record', function () {
    $this->actingAs(createHrmsLoginUser('hr'));
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-DUP');
    $payload = [
        'employee_id' => $employee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '4000',
        'net_salary' => '4000',
    ];

    $this->post(route('salaries.store'), $payload)->assertSessionHasNoErrors();
    $this->post(route('salaries.store'), [...$payload, 'gross_salary' => '9999', 'net_salary' => '9999'])
        ->assertSessionHasErrors('employee_id');
    $first = MonthlySalary::query()->sole();
    expect($first->gross_salary)->toBe('4000.00');

    $preview = app(MonthlySalaryBulkImportService::class)->preview(
        UploadedFile::fake()->createWithContent('duplicate.csv', "emp_num,salary_month,gross_salary,net_salary,remark\n{$employee->emp_num},2026-12,4000,4000,\n"),
        '2026-12',
        'AED',
    );
    expect($preview['valid_rows'])->toBeEmpty()
        ->and($preview['invalid_rows'][0]['error'])->toContain('already exists');

    $this->delete(route('salaries.destroy', $first));
    $this->post(route('salaries.store'), [...$payload, 'gross_salary' => '4500', 'net_salary' => '4500'])->assertSessionHasNoErrors();

    $live = MonthlySalary::query()->sole();
    expect($live->id)->not->toBe($first->id)
        ->and($live->gross_salary)->toBe('4500.00')
        ->and(MonthlySalary::withTrashed()->count())->toBe(2);
});

test('dashboard counts pending only among active employees even when an inactive employee has a record', function () {
    $this->actingAs(createHrmsLoginUser('hr'));
    $this->travelTo(now()->setDate(2026, 12, 15));
    $entered = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-ENT');
    createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-PEND');
    $draft = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-DRAFT');
    $left = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-GONE');
    foreach ([$entered, $left] as $employee) {
        MonthlySalary::query()->create([
            'employee_id' => $employee->emp_num,
            'gross_salary' => 1000,
            'total_deductions' => 0,
            'net_salary' => 1000,
            'salary_month' => '2026-12-01',
        ]);
    }
    MonthlySalary::query()->create([
        'employee_id' => $draft->emp_num,
        'gross_salary' => 4000,
        'total_deductions' => 0,
        'net_salary' => 4000,
        'salary_month' => '2026-12-01',
        'status' => MonthlySalary::STATUS_DRAFT,
    ]);
    $left->update(['status' => 0]);
    $activeCount = Employee::query()->where('status', 1)->count();

    $this->get(route('salaries.index'))
        ->assertInertia(fn ($page) => $page
            ->where('month', '2026-12')
            ->where('summary.total_employees', $activeCount)
            ->where('summary.salary_entered', 1)
            ->where('summary.salary_pending', $activeCount - 1)
            ->missing('summary.salary_drafts')
            ->where('summary.totals.AED.net_salary', 2000));

    $this->get(route('salaries.index', ['month' => '2026-11']))
        ->assertInertia(fn ($page) => $page
            ->where('month', '2026-11')
            ->where('summary.salary_entered', 0)
            ->where('summary.salary_pending', $activeCount)
            ->where('summary.totals.AED.net_salary', 0));
});

test('currency is normalized to upper case, unknown currencies are rejected, and totals are grouped per currency', function () {
    $this->actingAs(createHrmsLoginUser('finance'));
    $first = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-CUR1');
    $second = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-CUR2');

    $this->post(route('salaries.store'), [
        'employee_id' => $first->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '1000',
        'net_salary' => '1000',
        'currency' => ' usd ',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertSessionHasNoErrors();
    $this->post(route('salaries.store'), [
        'employee_id' => $second->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '2000',
        'net_salary' => '2000',
        'currency' => 'XYZ',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertSessionHasErrors('currency');
    $this->post(route('salaries.store'), [
        'employee_id' => $second->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '2000',
        'net_salary' => '2000',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertSessionHasNoErrors();

    expect(MonthlySalary::query()->where('employee_id', $first->emp_num)->value('currency'))->toBe('USD')
        ->and(MonthlySalary::query()->where('employee_id', $second->emp_num)->value('currency'))->toBe('AED');

    $this->get(route('salaries.index', ['month' => '2026-12']))
        ->assertInertia(fn ($page) => $page
            ->where('currencies', ['AED', 'SAR', 'INR', 'USD', 'EUR'])
            ->where('defaultCurrency', 'AED')
            ->has('summary.totals', 2)
            ->where('summary.totals.USD.gross_salary', 1000)
            ->where('summary.totals.AED.gross_salary', 2000)
            ->where('summary.totals.AED.total_deductions', 0)
            ->where('summary.totals.AED.net_salary', 2000)
            ->missing('histories'));

    $sarEmployee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-CUR3');
    $eurEmployee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-CUR4');
    $this->post(route('salaries.store'), [
        'employee_id' => $sarEmployee->emp_num,
        'salary_month' => '2026-12',
        'gross_salary' => '1500',
        'net_salary' => '1500',
        'currency' => 'SAR',
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertSessionHasNoErrors();

    $eurCsv = "emp_num,salary_month,gross_salary,net_salary,remark\n{$eurEmployee->emp_num},2026-12,2500,2500,\n";
    $preview = $this->post(route('salaries.import-preview'), [
        'month' => '2026-12',
        'currency' => 'EUR',
        'file' => UploadedFile::fake()->createWithContent('eur.csv', $eurCsv),
    ]);
    $query = parse_url((string) $preview->headers->get('Location'), PHP_URL_QUERY);
    parse_str((string) $query, $params);
    $this->post(route('salaries.import-confirm'), [
        'token' => $params['import_token'],
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertSessionHasNoErrors();

    expect(MonthlySalary::query()->where('employee_id', $sarEmployee->emp_num)->value('currency'))->toBe('SAR')
        ->and(MonthlySalary::query()->where('employee_id', $eurEmployee->emp_num)->value('currency'))->toBe('EUR');
});

test('comparison defaults to this month and last month and accepts two selected months', function () {
    $this->actingAs(createHrmsLoginUser('hr'));
    $this->travelTo(now()->setDate(2027, 1, 15));
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-COMPARE');
    foreach (['2027-01-01' => 3000, '2026-12-01' => 2000, '2026-10-01' => 1000] as $month => $gross) {
        MonthlySalary::query()->create([
            'employee_id' => $employee->emp_num,
            'salary_month' => $month,
            'gross_salary' => $gross,
            'total_deductions' => 100,
            'net_salary' => $gross - 100,
        ]);
    }

    $this->get(route('salaries.comparison'))
        ->assertInertia(fn ($page) => $page
            ->component('salaries/comparison')
            ->where('month', '2027-01')
            ->where('compareMonth', '2026-12')
            ->where('totals.0.current.net_salary', 2900)
            ->where('totals.0.comparison.net_salary', 1900));
    $this->get(route('salaries.comparison', ['month' => '2026-12', 'compare_month' => '2026-10']))
        ->assertInertia(fn ($page) => $page
            ->where('month', '2026-12')
            ->where('compareMonth', '2026-10')
            ->where('totals.0.current.gross_salary', 2000)
            ->where('totals.0.comparison.gross_salary', 1000));
});

test('salary records, employee history and changes paginate without dropping their filters', function () {
    $hr = createHrmsLoginUser('hr');
    $this->actingAs($hr);
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-PAGED');
    $base = ['gross_salary' => 1000, 'net_salary' => 1000, 'salary_month' => '2026-12-01'];
    $salary = MonthlySalary::query()->create([...$base, 'employee_id' => $employee->emp_num]);

    foreach (range(1, 25) as $index) {
        MonthlySalary::query()->create([...$base, 'employee_id' => "PAGE-{$index}"]);
        MonthlySalary::query()->create([...$base, 'employee_id' => $employee->emp_num, 'salary_month' => now()->setDate(2026, 12, 1)->subMonths($index)->toDateString()]);
    }

    foreach (range(1, 26) as $index) {
        MonthlySalaryHistory::query()->create([
            'monthly_salary_id' => $salary->id,
            'employee_id' => $employee->emp_num,
            'actor_id' => $hr->id,
            'actor_name' => $hr->name,
            'action' => 'updated',
            'new_values' => ['net_salary' => $index],
        ]);
    }
    $salary->delete();
    MonthlySalary::query()->create([...$base, 'employee_id' => $employee->emp_num]);

    foreach ([
        ['salaries.records', ['month' => '2026-12'], 'salaries'],
        ['salaries.employee-history', ['employee' => $employee->emp_num], 'salaries'],
        ['salaries.changes', ['month' => '2026-12'], 'histories'],
    ] as [$route, $filters, $prop]) {
        $this->get(route($route, $filters))->assertInertia(fn ($page) => $page
            ->has("{$prop}.data", 25)
            ->where("{$prop}.total", 26)
            ->where("{$prop}.next_page_url", route($route, [...$filters, 'page' => 2])));
        $this->get(route($route, [...$filters, 'page' => 2]))->assertInertia(fn ($page) => $page
            ->has("{$prop}.data", 1)
            ->where("{$prop}.current_page", 2));
        $this->get(route($route, [...$filters, 'per_page' => 10]))->assertInertia(fn ($page) => $page
            ->has("{$prop}.data", 10)
            ->where("{$prop}.per_page", 10)
            ->where("{$prop}.next_page_url", route($route, [...$filters, 'per_page' => 10, 'page' => 2])));
    }

    foreach (range(1, 11) as $index) {
        MonthlySalary::query()->create([
            ...$base,
            'employee_id' => "DRAFT-PAGE-{$index}",
            'status' => MonthlySalary::STATUS_DRAFT,
        ]);
    }

    $this->get(route('salaries.pending', ['month' => '2026-12', 'per_page' => 10]))->assertInertia(fn ($page) => $page
        ->has('salaries.data', 10)
        ->where('salaries.per_page', 10)
        ->where('salaries.total', 11)
        ->where('salaries.next_page_url', route('salaries.pending', ['month' => '2026-12', 'per_page' => 10, 'page' => 2])));
});

test('spreadsheet rows with skipped empty cells keep their column positions, and unsupported Excel formats get a clear message', function () {
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-SPARSE');
    $importService = app(MonthlySalaryBulkImportService::class);
    $cell = fn (string $value, string $attributes = ''): string => "<Cell {$attributes}><Data ss:Type=\"String\">{$value}</Data></Cell>";
    $xml = '<?xml version="1.0"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="S"><Table>'
        .'<Row>'.implode('', array_map($cell, ['remark', 'emp_num', 'salary_month', 'gross_salary', 'net_salary'])).'</Row>'
        .'<Row>'.$cell($employee->emp_num, 'ss:Index="2"').$cell('2026-12').$cell('5000').$cell('4500').'</Row>'
        .'</Table></Worksheet></Workbook>';

    $preview = $importService->preview(UploadedFile::fake()->createWithContent('sparse.xls', $xml), '2026-12', 'AED');

    expect($preview['invalid_rows'])->toBeEmpty()
        ->and($preview['valid_rows'])->toHaveCount(1)
        ->and($preview['valid_rows'][0]['remark'])->toBeNull()
        ->and($preview['valid_rows'][0]['net_salary'])->toBe(4500.0);

    expect(fn () => $importService->preview(UploadedFile::fake()->createWithContent('book.xlsx', 'PK'), '2026-12', 'AED'))
        ->toThrow(InvalidArgumentException::class, 'Upload an .xlsx file saved from the downloaded template.')
        ->and(fn () => $importService->preview(UploadedFile::fake()->createWithContent('old.xls', "\xD0\xCF\x11\xE0binary"), '2026-12', 'AED'))
        ->toThrow(InvalidArgumentException::class, 'Binary .xls files are not supported');
});

test('import validation is case-insensitive for employee numbers, accepts grouped amounts, and rejects impossible dates', function () {
    $first = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-Case');
    $badDay = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-Day');
    $badMonth = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-Month');
    $commaDecimals = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-Comma');
    $notNumber = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-Text');
    $lowerCode = strtolower($first->emp_num);
    $upperCode = strtoupper($first->emp_num);
    $csv = "emp_num,salary_month,gross_salary,net_salary,remark\n"
        ."{$lowerCode},2026-12,\"5,000.50\",4 500,ok\n"
        ."  {$upperCode} ,2026-12,1000,900,same employee different case\n"
        ."{$badDay->emp_num},2026-12-45,1000,900,bad day\n"
        ."{$badMonth->emp_num},2026-13,1000,900,bad month\n"
        ."{$commaDecimals->emp_num},2026-12,\"5,00\",\"4,50\",comma decimals\n"
        ."{$notNumber->emp_num},2026-12,abc,900,not a number\n";

    $preview = app(MonthlySalaryBulkImportService::class)->preview(
        UploadedFile::fake()->createWithContent('v.csv', $csv),
        '2026-12',
        'AED',
    );
    $errors = collect($preview['invalid_rows'])->pluck('error', 'row');

    expect($preview['valid_rows'])->toBeEmpty()
        ->and($errors[2])->toContain('appears more than once')
        ->and($errors[3])->toContain('appears more than once')
        ->and($errors[4])->toContain('not a valid date')
        ->and($errors[5])->toContain('not a valid date')
        ->and($errors[6])->toContain('Gross salary')
        ->and($errors[7])->toContain('Gross salary');

    $single = app(MonthlySalaryBulkImportService::class)->preview(
        UploadedFile::fake()->createWithContent('v2.csv', "emp_num,salary_month,gross_salary,net_salary,remark\n{$lowerCode},2026-12-01,\"5,000.50\",4 500,ok\n"),
        '2026-12',
        'AED',
    );

    expect($single['invalid_rows'])->toBeEmpty()
        ->and($single['valid_rows'][0]['employee_id'])->toBe($first->emp_num)
        ->and($single['valid_rows'][0]['gross_salary'])->toBe(5000.5)
        ->and($single['valid_rows'][0]['net_salary'])->toBe(4500.0);
});

test('import previews are kept per user, replaced by a newer upload, discardable, and expire', function () {
    $hr = createHrmsLoginUser('hr');
    $other = createHrmsLoginUser('finance');
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-PREV');
    $upload = fn (string $name) => $this->post(route('salaries.import-preview'), [
        'month' => '2026-12',
        'file' => UploadedFile::fake()->createWithContent($name, "emp_num,salary_month,gross_salary,net_salary,remark\n{$employee->emp_num},2026-12,1000,900,x\n"),
    ]);
    $tokenFrom = function ($response): string {
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['import_token'];
    };

    $this->actingAs($hr);
    $first = $tokenFrom($upload('a.csv'));
    $second = $tokenFrom($upload('b.csv'));

    $this->get(route('salaries.index', ['month' => '2026-12', 'import_token' => $first]))
        ->assertInertia(fn ($page) => $page->where('importPreview', null)->where('importExpired', true));
    $this->get(route('salaries.index', ['month' => '2026-12', 'import_token' => $second]))
        ->assertInertia(fn ($page) => $page->has('importPreview.valid_rows', 1));
    $this->get(route('salaries.import-errors', ['token' => $first]))->assertNotFound();

    $this->actingAs($other)
        ->get(route('salaries.index', ['month' => '2026-12', 'import_token' => $second]))
        ->assertInertia(fn ($page) => $page->where('importPreview', null)->where('importExpired', true));

    $this->actingAs($hr);
    $this->travel(61)->minutes();
    $this->get(route('salaries.index', ['month' => '2026-12', 'import_token' => $second]))
        ->assertInertia(fn ($page) => $page->where('importPreview', null)->where('importExpired', true));
    $this->post(route('salaries.import-confirm'), ['token' => $second])->assertSessionHasErrors('token');
    $this->travelBack();

    $third = $tokenFrom($upload('c.csv'));
    $this->delete(route('salaries.import-discard'), ['month' => '2026-12'])
        ->assertRedirect(route('salaries.index', ['month' => '2026-12']));
    $this->post(route('salaries.import-confirm'), ['token' => $third])->assertSessionHasErrors('token');
    expect(MonthlySalary::query()->count())->toBe(0);
});

test('removing a monthly salary preserves it and writes an audit entry', function () {
    $hr = createHrmsLoginUser('hr');
    $employee = createSalaryEmployee(createHrmsLoginUser('admin'), 'SAL-DELETE');
    $this->actingAs($hr);
    $salary = MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 4000,
        'total_deductions' => 100,
        'net_salary' => 3900,
        'salary_month' => '2026-12-01',
    ]);

    $this->delete(route('salaries.destroy', $salary))
        ->assertRedirect(route('salaries.records', ['month' => '2026-12']));

    expect($salary->fresh()?->trashed())->toBeTrue()
        ->and(MonthlySalaryHistory::query()->where('action', 'deleted')->exists())->toBeTrue();
    $this->assertSoftDeleted('monthly_salaries', ['id' => $salary->id]);
});

test('employees can only read their own active salary and hidden remarks are omitted', function () {
    $employeeUser = createHrmsLoginUser('admin');
    $employee = createSalaryEmployee($employeeUser, 'SAL-004');
    $otherEmployee = createSalaryEmployee(createHrmsLoginUser('hr'), 'SAL-005');
    MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 5000,
        'total_deductions' => 500,
        'net_salary' => 4500,
        'salary_month' => '2026-12-01',
        'remark' => 'Private remark',
        'remark_visible_to_employee' => false,
    ]);
    MonthlySalary::query()->create([
        'employee_id' => $otherEmployee->emp_num,
        'gross_salary' => 9000,
        'total_deductions' => 0,
        'net_salary' => 9000,
        'salary_month' => '2026-12-01',
        'remark' => 'Other employee',
        'remark_visible_to_employee' => true,
    ]);

    $this->actingAs($employeeUser, 'sanctum')
        ->getJson(route('api.v1.salary.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.net_salary', '4500.00')
        ->assertJsonPath('data.0.remark', null);

    MonthlySalary::query()->create([
        'employee_id' => $employee->emp_num,
        'gross_salary' => 4000,
        'total_deductions' => 0,
        'net_salary' => 4000,
        'salary_month' => '2025-11-01',
    ]);

    $this->actingAs($employeeUser, 'sanctum')
        ->getJson(route('api.v1.salary.index', ['year' => 2025]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.salary_month', '2025-11')
        ->assertJsonPath('data.0.net_salary', '4000.00');

    $this->actingAs($employeeUser, 'sanctum')
        ->getJson(route('api.v1.salary.index', ['year' => 'abc']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('year');
});

test('imported and created salary amounts are encrypted in the database and decrypted in admin and api responses', function () {
    $admin = createHrmsLoginUser('admin');
    $employeeUser = createHrmsLoginUser('hr');
    $employee = createSalaryEmployee($employeeUser, 'SAL-ENC');
    $this->actingAs($admin);

    $csv = "emp_num,salary_month,gross_salary,total_deductions,net_salary,remark\n"
        ."{$employee->emp_num},2026-12,5000,500,4500,Encrypted import\n";

    $previewResponse = $this->post(route('salaries.import-preview'), [
        'month' => '2026-12',
        'currency' => 'AED',
        'file' => UploadedFile::fake()->createWithContent('encrypted.csv', $csv),
    ]);
    $query = parse_url((string) $previewResponse->headers->get('Location'), PHP_URL_QUERY);
    parse_str((string) $query, $params);

    $this->post(route('salaries.import-confirm'), [
        'token' => $params['import_token'],
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertRedirect(route('salaries.index', ['month' => '2026-12']));

    $salary = MonthlySalary::query()->sole();
    $rawSalary = DB::table('monthly_salaries')->where('id', $salary->id)->first();
    $rawHistory = DB::table('monthly_salary_histories')->where('monthly_salary_id', $salary->id)->first();

    expect($rawSalary)->not->toBeNull()
        ->and($rawSalary->gross_salary)->not->toBe('5000.00')
        ->and($rawSalary->total_deductions)->not->toBe('500.00')
        ->and($rawSalary->net_salary)->not->toBe('4500.00')
        ->and(Crypt::decryptString((string) $rawSalary->gross_salary))->toBe('5000.00')
        ->and(Crypt::decryptString((string) $rawSalary->total_deductions))->toBe('500.00')
        ->and(Crypt::decryptString((string) $rawSalary->net_salary))->toBe('4500.00')
        ->and($rawHistory)->not->toBeNull()
        ->and(json_decode((string) $rawHistory->new_values, true))->toBeNull()
        ->and(json_decode(Crypt::decryptString((string) $rawHistory->new_values), true))
        ->toMatchArray([
            'gross_salary' => 5000,
            'total_deductions' => 500,
            'net_salary' => 4500,
        ]);

    $this->get(route('salaries.index', ['month' => '2026-12']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.totals.AED.gross_salary', 5000)
            ->where('summary.totals.AED.total_deductions', 500)
            ->where('summary.totals.AED.net_salary', 4500));

    $this->get(route('salaries.records', ['month' => '2026-12']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('salaries.data.0.gross_salary', '5000.00')
            ->where('salaries.data.0.total_deductions', '500.00')
            ->where('salaries.data.0.net_salary', '4500.00'));

    $this->actingAs($employeeUser, 'sanctum')
        ->getJson(route('api.v1.salary.index'))
        ->assertOk()
        ->assertJsonPath('data.0.gross_salary', '5000.00')
        ->assertJsonPath('data.0.total_deductions', '500.00')
        ->assertJsonPath('data.0.net_salary', '4500.00');

    $defaultEmployee = createSalaryEmployee(createHrmsLoginUser('hr'), 'SAL-ENC-DEF');
    $defaultSalary = MonthlySalary::query()->create([
        'employee_id' => $defaultEmployee->emp_num,
        'gross_salary' => 3000,
        'net_salary' => 3000,
        'salary_month' => '2026-12-01',
    ]);
    $rawDefault = DB::table('monthly_salaries')->where('id', $defaultSalary->id)->first();

    expect(Crypt::decryptString((string) $rawDefault?->total_deductions))->toBe('0.00')
        ->and($defaultSalary->fresh()?->total_deductions)->toBe('0.00');
});

test('import stores given values without auto-calculating deductions and validates math only when deductions are provided', function () {
    $admin = createHrmsLoginUser('admin');
    $leaveEmployee = createSalaryEmployee($admin, 'SAL-LEAVE');
    $mismatchEmployee = createSalaryEmployee($admin, 'SAL-MISMATCH');
    $missingNetEmployee = createSalaryEmployee($admin, 'SAL-NONET');
    $overGrossEmployee = createSalaryEmployee($admin, 'SAL-OVER');
    $this->actingAs($admin);

    $csv = "emp_num,salary_month,gross_salary,total_deductions,net_salary,remark\n"
        ."{$leaveEmployee->emp_num},2026-12,5000,,3500,Unpaid leave\n"
        ."{$mismatchEmployee->emp_num},2026-12,5000,500,4000,Mismatch with deduction\n"
        ."{$missingNetEmployee->emp_num},2026-12,5000,500,,Missing net\n"
        ."{$overGrossEmployee->emp_num},2026-12,5000,,5500,Net over gross\n";

    $previewResponse = $this->post(route('salaries.import-preview'), [
        'month' => '2026-12',
        'currency' => 'AED',
        'file' => UploadedFile::fake()->createWithContent('option-a.csv', $csv),
    ]);
    parse_str((string) parse_url((string) $previewResponse->headers->get('Location'), PHP_URL_QUERY), $query);

    $this->get(route('salaries.index', ['month' => '2026-12', 'import_token' => $query['import_token']]))
        ->assertInertia(fn ($page) => $page
            ->has('importPreview.valid_rows', 1)
            ->where('importPreview.valid_rows.0.employee_id', $leaveEmployee->emp_num)
            ->where('importPreview.valid_rows.0.total_deductions', 0)
            ->where('importPreview.valid_rows.0.net_salary', 3500)
            ->has('importPreview.invalid_rows', 3)
            ->where('importPreview.invalid_rows.0.error', 'Net salary must equal gross salary minus deductions.')
            ->where('importPreview.invalid_rows.1.error', 'Net salary must be a non-negative amount.')
            ->where('importPreview.invalid_rows.2.error', 'Net salary cannot exceed gross salary.'));

    $this->post(route('salaries.import-confirm'), [
        'token' => $query['import_token'],
        'status' => MonthlySalary::STATUS_ACTIVE,
    ])->assertSessionHasNoErrors();

    $salary = MonthlySalary::query()->where('employee_id', $leaveEmployee->emp_num)->sole();
    expect($salary->gross_salary)->toBe('5000.00')
        ->and($salary->total_deductions)->toBe('0.00')
        ->and($salary->net_salary)->toBe('3500.00');

    expect(fn () => app(MonthlySalaryBulkImportService::class)->preview(
        UploadedFile::fake()->createWithContent('missing-net-col.csv', "emp_num,salary_month,gross_salary,total_deductions\n{$missingNetEmployee->emp_num},2026-12,5000,500\n"),
        '2026-12',
        'AED',
    ))->toThrow(InvalidArgumentException::class, 'Use the template columns');
});
