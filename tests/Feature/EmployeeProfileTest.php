<?php

use App\Models\EmployeeProfile;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\EmployeeImportLogFileService;
use App\Support\SalesCrmRoles;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Never mass-delete Sales CRM tables. Only touch rows created inside each test.
 */
beforeEach(function () {
    $database = (string) config('database.connections.salescrm.database');

    expect($database)->toEndWith('_testing');

    if (! Schema::connection('salescrm')->hasTable('roles')) {
        return;
    }

    $sales = DB::connection('salescrm');

    foreach (['admin', 'hr', 'salesmanager'] as $role) {
        if (! $sales->table('roles')->where('name', $role)->exists()) {
            $sales->table('roles')->insert([
                'name' => $role,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    $this->departmentId = (int) $sales->table('departments')->max('id') + 1;
    $sales->table('departments')->insert([
        'id' => $this->departmentId,
        'name' => 'Employee Test Department',
        'code' => 'EMP-TEST-DEPT',
        'status' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $this->organisation = Organisation::query()->create([
        'org_name' => 'Employee Upload Test Org',
        'short_name' => 'YM',
        'status' => 1,
    ]);
});

afterEach(function () {
    // Clean only the emails/emp_nums this suite creates — never truncate tables.
    $sales = DB::connection('salescrm');
    $testEmails = [
        'test.employee@example.com',
        'optional.division@example.com',
        'old.employee@example.com',
        'delete.me@example.com',
        'upload.employee@example.com',
        'missing.department@example.com',
        'signature.employee@example.com',
        'code.backfill@example.com',
        'active.phone@example.com',
        'inactive.phone@example.com',
        'new.phone@example.com',
        'active.listing@example.com',
        'inactive.listing@example.com',
    ];
    $testEmpNums = ['T-9001', 'T-9002', 'T-9003', 'T-9999', 'T-9010', 'T-9011', 'T-9016', 'T-9021', 'T-PHONE-ACTIVE', 'T-PHONE-INACTIVE', 'T-PHONE-NEW', 'T-LIST-ACTIVE', 'T-LIST-INACTIVE'];
    if (isset($this->codeBackfillEmail)) {
        $testEmails[] = $this->codeBackfillEmail;
        $testEmpNums[] = $this->codeBackfillEmpNum;
    }

    $userIds = $sales->table('users')->whereIn('email', $testEmails)->pluck('id');
    $employeeIds = $sales->table('employees')->whereIn('emp_num', $testEmpNums)->pluck('id');

    if ($employeeIds->isNotEmpty()) {
        EmployeeProfile::withTrashed()->whereIn('employee_id', $employeeIds)->forceDelete();
        $sales->table('employees')->whereIn('id', $employeeIds)->delete();
    }

    if ($userIds->isNotEmpty()) {
        SalesCrmRoles::revokeAllRolesForUsers($userIds->all());
        $sales->table('users')->whereIn('id', $userIds)->delete();
    }

    $sales->table('departments')->where('code', 'EMP-TEST-DEPT')->delete();
    Organisation::query()->where('org_name', 'Employee Upload Test Org')->delete();
});

test('guests cannot access employees', function () {
    $this->get(route('employees.index'))->assertRedirect(route('login'));
});

test('authenticated users can view the employees index', function () {
    $user = createHrmsLoginUser('admin');

    $this->actingAs($user)
        ->withoutVite()
        ->get(route('employees.index'))
        ->assertOk();
});

test('authenticated users can create an employee across salescrm and hrms', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employees.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('employees/create')
            ->where('genderOptions', [
                ['value' => 'M', 'label' => 'Male'],
                ['value' => 'F', 'label' => 'Female'],
            ])
            ->where('religionOptions', collect(config('params.leave_type.religion_options'))
                ->map(fn (string $religion) => ['value' => $religion, 'label' => $religion])
                ->all()));

    $this->actingAs($admin)
        ->post(route('employees.store'), [
            'name' => 'Test Employee',
            'email' => 'test.employee@example.com',
            'password' => 'Password123!',
            'roles' => 'salesmanager',
            'emp_num' => 'T-9001',
            'phone' => '+971500009001',
            'organisation_id' => $this->organisation->id,
            'joining_date' => '2020-01-02',
            'designation' => 'Engineer',
            'department_id' => $this->departmentId,
            'division' => 'ops',
            'employment_status' => 'fulltime',
            'status' => 1,
            'has_report' => 1,
            'nationality' => 'Indian',
            'personal_email' => 'personal@example.com',
            'gender' => 'M',
            'religion' => 'Islam',
            'visa_from' => 'External Visa Unit',
        ])
        ->assertSessionDoesntHaveErrors()
        ->assertRedirect();

    $crmUser = SalesCrmUser::query()->where('email', 'test.employee@example.com')->first();
    expect($crmUser)->not->toBeNull();

    $employee = Employee::query()->where('emp_num', 'T-9001')->first();
    expect($employee)->not->toBeNull()
        ->and($employee->user_id)->toBe($crmUser->id)
        ->and($employee->designation)->toBe('Engineer')
        ->and($employee->employee_code)->toMatch('/^YM\d{3,}$/');

    $this->assertDatabaseHas('employee_profiles', [
        'employee_id' => $employee->id,
        'nationality' => 'Indian',
        'personal_email' => 'personal@example.com',
        'religion' => 'Islam',
        'visa_from' => 'External Visa Unit',
    ]);

    $filters = [
        'search' => $crmUser->email,
        'name' => $crmUser->name,
        'designation' => $employee->designation,
        'department_id' => $this->departmentId,
        'organisation_id' => $this->organisation->id,
        'status' => 1,
    ];

    $this->get(route('employees.index', [...$filters, 'per_page' => 25]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('employees/index')
            ->where('employees.per_page', 25)
            ->where('employees.total', 1)
            ->has('employees.data', 1)
            ->where('employees.data.0.id', $employee->id)
            ->where('employees.data.0.emp_num', $employee->emp_num)
            ->where('employees.data.0.joining_date', '2020-01-02')
            ->where('employees.data.0.organisation_name', $this->organisation->org_name)
            ->where('filters.designation', $employee->designation)
            ->missing('filterOptions.referenceNumbers')
            ->missing('filterOptions.joiningYears'));

    $this->get(route('employees.index', [...$filters, 'status' => 0]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('employees.data', 0)
            ->where('employees.total', 0)
            ->where('filters.status', '0')
            ->where('filterOptions.designations', fn ($designations) => $designations->contains($employee->designation)));

    $this->actingAs($admin)
        ->get(route('employees.edit', $employee))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('employees/edit')
            ->where('employee.email', 'test.employee@example.com')
            ->where('employee.profile.personal_email', 'personal@example.com')
            ->where('genderOptions.0.value', 'M')
            ->where('religionOptions.2.value', 'Islam'));

    $this->actingAs($admin)
        ->get(route('employees.show', $employee))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('employees/show')
            ->where('employee.email', 'test.employee@example.com')
            ->where('employee.profile.personal_email', 'personal@example.com'));

    $roleId = DB::connection('salescrm')->table('roles')->where('name', 'salesmanager')->value('id');
    expect(
        DB::connection('salescrm')
            ->table('model_has_roles')
            ->where('model_id', $crmUser->id)
            ->where('role_id', $roleId)
            ->exists()
    )->toBeTrue();
});

test('employee creation requires an organisation and joining date', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->post(route('employees.store'), [
            'name' => 'Missing Details Employee',
            'email' => 'missing.details@example.com',
            'password' => 'Password123!',
            'roles' => 'salesmanager',
            'emp_num' => 'T-9020',
            'designation' => 'Engineer',
            'department_id' => $this->departmentId,
        ])
        ->assertSessionHasErrors(['organisation_id', 'joining_date']);
});

test('employees:generate-codes dry-runs by default, omits inactive employees, replaces active null and existing codes in ORG001 format, preserves all other fields, and writes an import-style log file', function () {
    Storage::fake('local');

    $sales = DB::connection('salescrm');
    $sales->beginTransaction();

    try {
        $existingYmCount = Employee::query()
            ->where('organisation_id', $this->organisation->id)
            ->where('status', 1)
            ->count();
        $existingYmBeforeDateCount = Employee::query()
            ->where('organisation_id', $this->organisation->id)
            ->where('status', 1)
            ->whereNotNull('joining_date')
            ->whereDate('joining_date', '<=', '2021-06-07')
            ->count();
        $nextOrgId = max(
            (int) Organisation::withTrashed()->max('id'),
            (int) Employee::query()->max('organisation_id'),
        ) + 1;

        $yaOrg = new Organisation([
            'org_name' => 'Yes Automations Test',
            'short_name' => 'YA',
            'status' => 1,
        ]);
        $yaOrg->id = $nextOrgId;
        $yaOrg->save();

        $ymsOrg = new Organisation([
            'org_name' => 'Yes Machinery Saudi Test',
            'short_name' => 'YMS',
            'status' => 1,
        ]);
        $ymsOrg->id = $nextOrgId + 1;
        $ymsOrg->save();

        $createEmployee = function (string $name, string $empNum, ?int $orgId, ?string $existingCode, ?string $joiningDate, int $status = 1) use ($sales): Employee {
            $user = SalesCrmUser::query()->create([
                'name' => $name,
                'email' => fake()->unique()->safeEmail(),
                'password' => 'Password123!',
                'email_verified_at' => now(),
            ]);

            $employee = Employee::query()->create([
                'user_id' => $user->id,
                'emp_num' => $empNum,
                'organisation_id' => $orgId,
                'employee_code' => $existingCode,
                'joining_date' => $joiningDate,
                'designation' => 'Engineer',
                'division' => 'ops',
                'status' => $status,
            ]);

            $sales->table('employees')
                ->where('id', $employee->id)
                ->update(['updated_at' => '2024-01-01 00:00:00']);

            return $employee->fresh();
        };

        $ymNull = $createEmployee('YM Null Code', 'T-9021-'.fake()->uuid(), $this->organisation->id, null, null);
        $ymExisting = $createEmployee('YM Existing Code', 'T-9022-'.fake()->uuid(), $this->organisation->id, 'YMEMP20210607000001', '2021-06-07');
        $yaInactive = $createEmployee('YA Inactive Code', 'T-9026-'.fake()->uuid(), $yaOrg->id, 'YA001', '2021-01-01', 0);
        $yaExisting = $createEmployee('YA Existing Code', 'T-9023-'.fake()->uuid(), $yaOrg->id, 'OLD-YA-99', '2022-02-03');
        $yaEarlier = $createEmployee('YA Earlier Joiner', 'T-9027-'.fake()->uuid(), $yaOrg->id, null, '2020-01-15');
        $yaNullJoining = $createEmployee('YA Null Joiner', 'T-9028-'.fake()->uuid(), $yaOrg->id, null, null);
        $ymsNull = $createEmployee('YMS Null Code', 'T-9024-'.fake()->uuid(), $ymsOrg->id, '', '2023-03-04');
        $skippedNoOrg = $createEmployee('No Org Employee', 'T-9025-'.fake()->uuid(), null, 'KEEP-ME', null);

        $this->artisan('employees:generate-codes')
            ->expectsOutputToContain('Dry run only')
            ->assertExitCode(0);

        expect($ymNull->fresh()->employee_code)->toBeNull()
            ->and($ymExisting->fresh()->employee_code)->toBe('YMEMP20210607000001')
            ->and($yaInactive->fresh()->employee_code)->toBe('YA001')
            ->and($yaExisting->fresh()->employee_code)->toBe('OLD-YA-99')
            ->and($yaEarlier->fresh()->employee_code)->toBeNull()
            ->and($yaNullJoining->fresh()->employee_code)->toBeNull()
            ->and($ymsNull->fresh()->employee_code)->toBe('')
            ->and($skippedNoOrg->fresh()->employee_code)->toBe('KEEP-ME')
            ->and(Storage::disk('local')->files('employee-import-logs'))->toBe([]);

        $this->artisan('employees:generate-codes', ['--force' => true])
            ->assertExitCode(0);

        $expectedYmDated = 'YM'.str_pad((string) ($existingYmBeforeDateCount + 1), 3, '0', STR_PAD_LEFT);
        $expectedYmNull = 'YM'.str_pad((string) ($existingYmCount + 2), 3, '0', STR_PAD_LEFT);

        $ymNullFresh = $ymNull->fresh();
        $ymExistingFresh = $ymExisting->fresh();
        $yaInactiveFresh = $yaInactive->fresh();
        $yaExistingFresh = $yaExisting->fresh();
        $yaEarlierFresh = $yaEarlier->fresh();
        $yaNullJoiningFresh = $yaNullJoining->fresh();
        $ymsNullFresh = $ymsNull->fresh();
        $skippedFresh = $skippedNoOrg->fresh();

        expect($ymExistingFresh->employee_code)->toBe($expectedYmDated)
            ->and($ymNullFresh->employee_code)->toBe($expectedYmNull)
            ->and($yaInactiveFresh->employee_code)->toBe('YA001')
            ->and($yaEarlierFresh->employee_code)->toBe('YA002')
            ->and($yaExistingFresh->employee_code)->toBe('YA003')
            ->and($yaNullJoiningFresh->employee_code)->toBe('YA004')
            ->and($ymsNullFresh->employee_code)->toBe('YMS001')
            ->and($skippedFresh->employee_code)->toBe('KEEP-ME')
            ->and($ymExistingFresh->emp_num)->toBe($ymExisting->emp_num)
            ->and($ymExistingFresh->designation)->toBe('Engineer')
            ->and($ymExistingFresh->division)->toBe('ops')
            ->and($ymExistingFresh->joining_date?->format('Y-m-d'))->toBe('2021-06-07')
            ->and($ymExistingFresh->updated_at?->format('Y-m-d H:i:s'))->toBe('2024-01-01 00:00:00')
            ->and($ymNullFresh->updated_at?->format('Y-m-d H:i:s'))->toBe('2024-01-01 00:00:00');

        $logFiles = Storage::disk('local')->files('employee-import-logs');
        expect($logFiles)->toHaveCount(1);

        $log = json_decode(Storage::disk('local')->get($logFiles[0]), true, flags: JSON_THROW_ON_ERROR);
        $recordsByEmployeeId = collect($log['records'])->keyBy('employee_id');

        expect($log['file_name'])->toBe('Employee code generation (employees:generate-codes)')
            ->and($log['status'])->toBe('completed_with_errors')
            ->and($recordsByEmployeeId->has($yaInactive->id))->toBeFalse()
            ->and($recordsByEmployeeId[$ymExisting->id]['action'])->toBe('updated')
            ->and($recordsByEmployeeId[$ymExisting->id]['changes']['Employee Code'])->toBe(['old' => 'YMEMP20210607000001', 'new' => $expectedYmDated])
            ->and($recordsByEmployeeId[$ymNull->id]['action'])->toBe('updated')
            ->and($recordsByEmployeeId[$ymNull->id]['changes']['Employee Code'])->toBe(['old' => null, 'new' => $expectedYmNull])
            ->and($recordsByEmployeeId[$yaEarlier->id]['changes']['Employee Code'])->toBe(['old' => null, 'new' => 'YA002'])
            ->and($recordsByEmployeeId[$yaExisting->id]['changes']['Employee Code'])->toBe(['old' => 'OLD-YA-99', 'new' => 'YA003'])
            ->and($recordsByEmployeeId[$yaNullJoining->id]['changes']['Employee Code'])->toBe(['old' => null, 'new' => 'YA004'])
            ->and($recordsByEmployeeId[$ymsNull->id]['changes']['Employee Code'])->toBe(['old' => '', 'new' => 'YMS001'])
            ->and(collect($log['errors'])->pluck('employee_id'))->toContain($skippedNoOrg->id);

        $batches = app(EmployeeImportLogFileService::class)->all('YA Existing Code');
        expect($batches)->toHaveCount(1)
            ->and($batches[0]['file_name'])->toBe('Employee code generation (employees:generate-codes)')
            ->and($batches[0]['summary']['updated'])->toBeGreaterThanOrEqual(4);
    } finally {
        $sales->rollBack();
    }
});

test('employees:update-specific-codes dry-runs by default, swaps only the 3 matched employees when forced, preserves all other fields, and writes a log file', function () {
    Storage::fake('local');

    $sales = DB::connection('salescrm');
    $sales->beginTransaction();

    try {
        // Isolate from any existing rows in salescrm_testing within this rolled-back transaction.
        $sales->table('employees')
            ->whereIn('emp_num', ['Y1214-01', 'Y1114-02', 'Y1114-03'])
            ->orWhereIn('employee_code', ['YM001', 'YM002', 'YM003'])
            ->update(['employee_code' => null]);
        $sales->table('employees')
            ->whereIn('emp_num', ['Y1214-01', 'Y1114-02', 'Y1114-03'])
            ->delete();
        $sales->table('users')
            ->whereIn('email', ['philips@yesmachinery.ae', 'basanth@yesmachinery.ae', 'marketing@yesmachinery.ae'])
            ->delete();

        $createTarget = function (string $name, string $email, string $empNum, string $phone, string $code) use ($sales): Employee {
            $user = SalesCrmUser::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => 'Password123!',
                'email_verified_at' => now(),
            ]);

            $employee = Employee::query()->create([
                'user_id' => $user->id,
                'emp_num' => $empNum,
                'phone' => $phone,
                'employee_code' => $code,
                'organisation_id' => $this->organisation->id,
                'designation' => 'Manager',
                'division' => 'Steel Division',
                'status' => 1,
            ]);

            $sales->table('employees')
                ->where('id', $employee->id)
                ->update(['updated_at' => '2024-01-01 00:00:00']);

            return $employee->fresh();
        };

        $shikku = $createTarget('Shikku Philip', 'philips@yesmachinery.ae', 'Y1214-01', '+971566886721', 'YM003');
        $basanth = $createTarget('Basanth Raghavan', 'basanth@yesmachinery.ae', 'Y1114-02', '+971508993781', 'YM001');
        $aiswarya = $createTarget('Aiswarya Radhakrishnan Nair', 'marketing@yesmachinery.ae', 'Y1114-03', '+971509456654', 'YM002');
        $bystander = $createTarget('Bystander Employee', 'bystander.'.fake()->uuid().'@example.com', 'OTHER-'.fake()->uuid(), '+971501112233', 'YM099');

        $this->artisan('employees:update-specific-codes')
            ->expectsOutputToContain('Dry run only')
            ->assertExitCode(0);

        expect($shikku->fresh()->employee_code)->toBe('YM003')
            ->and($basanth->fresh()->employee_code)->toBe('YM001')
            ->and($aiswarya->fresh()->employee_code)->toBe('YM002')
            ->and($bystander->fresh()->employee_code)->toBe('YM099')
            ->and(Storage::disk('local')->files('employee-import-logs'))->toBe([]);

        $this->artisan('employees:update-specific-codes', ['--force' => true])
            ->expectsOutputToContain('Updated 3 employee code(s).')
            ->assertExitCode(0);

        expect($shikku->fresh()->employee_code)->toBe('YM001')
            ->and($basanth->fresh()->employee_code)->toBe('YM002')
            ->and($aiswarya->fresh()->employee_code)->toBe('YM003')
            ->and($bystander->fresh()->employee_code)->toBe('YM099')
            ->and($shikku->fresh()->updated_at?->format('Y-m-d H:i:s'))->toBe('2024-01-01 00:00:00')
            ->and($basanth->fresh()->updated_at?->format('Y-m-d H:i:s'))->toBe('2024-01-01 00:00:00')
            ->and($aiswarya->fresh()->updated_at?->format('Y-m-d H:i:s'))->toBe('2024-01-01 00:00:00');

        $logFiles = Storage::disk('local')->files('employee-import-logs');
        expect($logFiles)->toHaveCount(1);

        $log = json_decode(Storage::disk('local')->get($logFiles[0]), true, flags: JSON_THROW_ON_ERROR);
        $recordsById = collect($log['records'])->keyBy('employee_id');

        expect($log['file_name'])->toBe('Specific employee code update (employees:update-specific-codes)')
            ->and($log['status'])->toBe('completed')
            ->and($recordsById[$shikku->id]['changes']['Employee Code'])->toBe(['old' => 'YM003', 'new' => 'YM001'])
            ->and($recordsById[$basanth->id]['changes']['Employee Code'])->toBe(['old' => 'YM001', 'new' => 'YM002'])
            ->and($recordsById[$aiswarya->id]['changes']['Employee Code'])->toBe(['old' => 'YM002', 'new' => 'YM003']);
    } finally {
        $sales->rollBack();
    }
});

test('employees:update-specific-codes fails without saving when phone mismatches or another employee holds a target code', function () {
    Storage::fake('local');

    $sales = DB::connection('salescrm');
    $sales->beginTransaction();

    try {
        $sales->table('employees')
            ->whereIn('emp_num', ['Y1214-01', 'Y1114-02', 'Y1114-03'])
            ->orWhereIn('employee_code', ['YM001', 'YM002', 'YM003'])
            ->update(['employee_code' => null]);
        $sales->table('employees')
            ->whereIn('emp_num', ['Y1214-01', 'Y1114-02', 'Y1114-03'])
            ->delete();
        $sales->table('users')
            ->whereIn('email', ['philips@yesmachinery.ae', 'basanth@yesmachinery.ae', 'marketing@yesmachinery.ae'])
            ->delete();

        $createTarget = function (string $name, string $email, string $empNum, string $phone, string $code): Employee {
            $user = SalesCrmUser::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => 'Password123!',
                'email_verified_at' => now(),
            ]);

            return Employee::query()->create([
                'user_id' => $user->id,
                'emp_num' => $empNum,
                'phone' => $phone,
                'employee_code' => $code,
                'organisation_id' => $this->organisation->id,
                'designation' => 'Manager',
                'division' => 'Steel Division',
                'status' => 1,
            ]);
        };

        $shikku = $createTarget('Shikku Philip', 'philips@yesmachinery.ae', 'Y1214-01', '+971566886721', 'YM003');
        $basanth = $createTarget('Basanth Raghavan', 'basanth@yesmachinery.ae', 'Y1114-02', '+971500000000', 'YM004');
        $aiswarya = $createTarget('Aiswarya Radhakrishnan Nair', 'marketing@yesmachinery.ae', 'Y1114-03', '+971509456654', 'YM002');
        $outsider = $createTarget('Outsider', 'outsider.'.fake()->uuid().'@example.com', 'OUT-'.fake()->uuid(), '+971509998877', 'YM001');

        $this->artisan('employees:update-specific-codes')
            ->expectsOutputToContain('Phone mismatch for [Y1114-02]')
            ->expectsOutputToContain('Target code [YM001] is already assigned to another employee')
            ->expectsOutputToContain('Validation failed. No changes were saved.')
            ->assertExitCode(1);

        $this->artisan('employees:update-specific-codes', ['--force' => true])
            ->expectsOutputToContain('Validation failed. No changes were saved.')
            ->assertExitCode(1);

        expect($shikku->fresh()->employee_code)->toBe('YM003')
            ->and($basanth->fresh()->employee_code)->toBe('YM004')
            ->and($aiswarya->fresh()->employee_code)->toBe('YM002')
            ->and($outsider->fresh()->employee_code)->toBe('YM001')
            ->and(Storage::disk('local')->files('employee-import-logs'))->toBe([]);
    } finally {
        $sales->rollBack();
    }
});

test('employee full names reject numbers and special characters', function () {
    $admin = createHrmsLoginUser('admin');
    $payload = [
        'email' => 'invalid.name@example.com',
        'password' => 'Password123!',
        'roles' => 'salesmanager',
        'emp_num' => 'T-9012',
        'designation' => 'Engineer',
        'department_id' => $this->departmentId,
    ];

    foreach ([
        'Employee 123',
        'Employee@Name',
        "O'Connor",
        'Smith-Jones',
        'Dr. Smith',
    ] as $name) {
        $this->actingAs($admin)
            ->post(route('employees.store'), [...$payload, 'name' => $name])
            ->assertSessionHasErrors(['name']);
    }
});

test('employee phone fields require between 7 and 20 characters', function () {
    $admin = createHrmsLoginUser('admin');
    $payload = [
        'name' => 'Phone Test Employee',
        'email' => 'phone.test@example.com',
        'password' => 'Password123!',
        'roles' => 'salesmanager',
        'emp_num' => 'T-9013',
        'designation' => 'Engineer',
        'department_id' => $this->departmentId,
    ];

    foreach (['phone', 'personal_mobile', 'emergency_mobile', 'home_mobile', 'home_emergency_mobile'] as $field) {
        foreach (['123456', str_repeat('1', 21)] as $value) {
            $this->actingAs($admin)
                ->post(route('employees.store'), [...$payload, $field => $value])
                ->assertSessionHasErrors([$field]);
        }
    }
});

test('admin employee creation rejects an active employee phone but allows an inactive employee phone', function () {
    $admin = createHrmsLoginUser('admin');

    $activeUser = SalesCrmUser::query()->create([
        'name' => 'Active Phone Employee',
        'email' => 'active.phone@example.com',
        'password' => 'Password123!',
    ]);
    Employee::query()->create([
        'user_id' => $activeUser->id,
        'emp_num' => 'T-PHONE-ACTIVE',
        'phone' => '+971501234567',
        'designation' => 'Engineer',
        'department_id' => $this->departmentId,
        'status' => 1,
    ]);

    $payload = [
        'name' => 'New Phone Employee',
        'email' => 'new.phone@example.com',
        'password' => 'Password123!',
        'roles' => 'salesmanager',
        'emp_num' => 'T-PHONE-NEW',
        'organisation_id' => $this->organisation->id,
        'joining_date' => '2020-01-02',
        'designation' => 'Engineer',
        'department_id' => $this->departmentId,
        'phone' => '+971501234567',
    ];

    $this->actingAs($admin)
        ->post(route('employees.store'), $payload)
        ->assertSessionHasErrors(['phone']);

    $inactiveUser = SalesCrmUser::query()->create([
        'name' => 'Inactive Phone Employee',
        'email' => 'inactive.phone@example.com',
        'password' => 'Password123!',
    ]);
    Employee::query()->create([
        'user_id' => $inactiveUser->id,
        'emp_num' => 'T-PHONE-INACTIVE',
        'phone' => '+971509876543',
        'designation' => 'Engineer',
        'department_id' => $this->departmentId,
        'status' => 0,
    ]);

    $this->actingAs($admin)
        ->post(route('employees.store'), [
            ...$payload,
            'phone' => '+971509876543',
        ])
        ->assertSessionDoesntHaveErrors()
        ->assertRedirect();

    expect(Employee::query()->where('emp_num', 'T-PHONE-NEW')->value('phone'))
        ->toBe('+971509876543');
});

test('employee date of birth fields reject future dates', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->post(route('employees.store'), [
            'name' => 'Future Date Employee',
            'email' => 'future.date@example.com',
            'password' => 'Password123!',
            'roles' => 'salesmanager',
            'emp_num' => 'T-9014',
            'designation' => 'Engineer',
            'department_id' => $this->departmentId,
            'dob_personal' => now()->addDay()->toDateString(),
            'dob_passport' => now()->addDay()->toDateString(),
        ])
        ->assertSessionHasErrors(['dob_personal', 'dob_passport']);
});

test('employee profile photo larger than 5 MB returns a validation error', function () {
    Storage::fake('public');

    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->post(route('employees.store'), [
            'name' => 'Large Photo Employee',
            'email' => 'large.photo@example.com',
            'password' => 'Password123!',
            'roles' => 'salesmanager',
            'emp_num' => 'T-9015',
            'designation' => 'Engineer',
            'department_id' => $this->departmentId,
            'image_url' => UploadedFile::fake()->image('large.jpg')->size(5121),
        ])
        ->assertSessionHasErrors(['image_url']);

    expect(SalesCrmUser::query()->where('email', 'large.photo@example.com')->exists())->toBeFalse();
});

test('employee profile signature is optional and an uploaded signature is stored', function () {
    Storage::fake('public');

    $admin = createHrmsLoginUser('admin');
    $signature = UploadedFile::fake()->image('signature.png', 240, 100);

    $this->actingAs($admin)
        ->post(route('employees.store'), [
            'name' => 'Signature Employee',
            'email' => 'signature.employee@example.com',
            'password' => 'Password123!',
            'roles' => 'salesmanager',
            'emp_num' => 'T-9016',
            'phone' => '+971500009016',
            'organisation_id' => $this->organisation->id,
            'joining_date' => '2020-01-02',
            'designation' => 'Engineer',
            'department_id' => $this->departmentId,
            'profile_signature' => $signature,
        ])
        ->assertSessionDoesntHaveErrors()
        ->assertRedirect();

    $employee = Employee::query()->where('emp_num', 'T-9016')->firstOrFail();
    $profile = EmployeeProfile::query()->where('employee_id', $employee->id)->firstOrFail();

    expect($profile->signature_path)->not->toBeNull();
    Storage::disk('public')->assertExists($profile->signature_path);

    $this->actingAs($admin)
        ->get(route('employees.edit', $employee))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('employee.profile.signature_url', asset('storage/'.$profile->signature_path)));
});

test('employee division is optional on create and edit', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->post(route('employees.store'), [
            'name' => 'Optional Division Employee',
            'email' => 'optional.division@example.com',
            'password' => 'Password123!',
            'roles' => 'salesmanager',
            'emp_num' => 'T-9010',
            'phone' => '+971500009010',
            'organisation_id' => $this->organisation->id,
            'joining_date' => '2020-01-02',
            'designation' => 'Engineer',
            'department_id' => $this->departmentId,
        ])
        ->assertRedirect();

    $employee = Employee::query()->where('emp_num', 'T-9010')->firstOrFail();

    expect($employee->division)->toBe('');

    $this->actingAs($admin)
        ->put(route('employees.update', $employee), [
            'name' => 'Optional Division Employee',
            'email' => 'optional.division@example.com',
            'emp_num' => 'T-9010',
            'phone' => '+971500009010',
            'designation' => 'Engineer',
            'department_id' => $this->departmentId,
            'division' => '',
        ])
        ->assertRedirect(route('employees.show', $employee));

    expect($employee->fresh()->division)->toBe('');
});

test('work phone is required when creating and editing an employee', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->from(route('employees.create'))
        ->post(route('employees.store'), [
            'name' => 'Missing Phone Employee',
            'email' => 'missing.phone@example.com',
            'password' => 'Password123!',
            'roles' => 'salesmanager',
            'emp_num' => 'T-9017',
            'organisation_id' => $this->organisation->id,
            'joining_date' => '2020-01-02',
            'designation' => 'Engineer',
            'department_id' => $this->departmentId,
        ])
        ->assertSessionHasErrors(['phone']);

    $user = SalesCrmUser::query()->create([
        'name' => 'Missing Phone Employee',
        'email' => 'missing.phone@example.com',
        'password' => 'Password123!',
        'email_verified_at' => now(),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'T-9017',
        'designation' => 'Engineer',
        'division' => '',
        'status' => 1,
        'has_report' => false,
    ]);

    try {
        $this->actingAs($admin)
            ->from(route('employees.edit', $employee))
            ->put(route('employees.update', $employee), [
                'name' => 'Missing Phone Employee',
                'email' => 'missing.phone@example.com',
                'emp_num' => 'T-9017',
                'designation' => 'Engineer',
                'department_id' => $this->departmentId,
                'phone' => '',
            ])
            ->assertSessionHasErrors(['phone']);
    } finally {
        $employee->delete();
        $user->delete();
    }
});

test('department is required when creating and editing an employee', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->from(route('employees.create'))
        ->post(route('employees.store'), [
            'name' => 'Missing Department Employee',
            'email' => 'missing.department@example.com',
            'password' => 'Password123!',
            'roles' => 'salesmanager',
            'emp_num' => 'T-9011',
            'designation' => 'Engineer',
        ])
        ->assertSessionHasErrors(['department_id']);

    $user = SalesCrmUser::query()->create([
        'name' => 'Missing Department Employee',
        'email' => 'missing.department@example.com',
        'password' => 'Password123!',
        'email_verified_at' => now(),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'T-9011',
        'designation' => 'Engineer',
        'division' => '',
        'status' => 1,
        'has_report' => false,
    ]);

    $this->actingAs($admin)
        ->from(route('employees.edit', $employee))
        ->put(route('employees.update', $employee), [
            'name' => 'Missing Department Employee',
            'email' => 'missing.department@example.com',
            'emp_num' => 'T-9011',
            'designation' => 'Engineer',
            'department_id' => '',
        ])
        ->assertSessionHasErrors(['department_id']);
});

test('authenticated users can update an employee', function () {
    $admin = createHrmsLoginUser('admin');

    $crmUser = SalesCrmUser::query()->create([
        'name' => 'Old Name',
        'email' => 'old.employee@example.com',
        'password' => 'Password123!',
        'email_verified_at' => now(),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $crmUser->id,
        'emp_num' => 'T-9002',
        'designation' => 'Analyst',
        'division' => 'sd',
        'status' => 1,
        'has_report' => true,
    ]);

    EmployeeProfile::query()->create([
        'employee_id' => $employee->id,
        'nationality' => 'Indian',
    ]);

    $payload = [
        'name' => 'New Name',
        'email' => 'old.employee@example.com',
        'emp_num' => 'T-9002',
        'phone' => '+971500009002',
        'designation' => 'Senior Analyst',
        'department_id' => $this->departmentId,
        'division' => 'sd',
        'status' => 1,
        'has_report' => 1,
        'nationality' => 'Emirati',
        'total_experience' => '9.94',
    ];

    $this->mock(UncompromisedVerifier::class)->shouldReceive('verify')->once()->andReturnTrue();
    $environment = app()->environment();
    app()->instance('env', 'production');

    try {
        $this->actingAs($admin)
            ->put(route('employees.update', $employee), [...$payload, 'password' => 'Abcd12!'])
            ->assertSessionHasErrors('password');

        $this->put(route('employees.update', $employee), [...$payload, 'password' => 'Abcde12!'])
            ->assertSessionDoesntHaveErrors()
            ->assertRedirect(route('employees.show', $employee));
    } finally {
        app()->instance('env', $environment);
    }

    expect($employee->fresh()->designation)->toBe('Senior Analyst')
        ->and($crmUser->fresh()->name)->toBe('New Name')
        ->and(Hash::check('Abcde12!', $crmUser->fresh()->password))->toBeTrue();

    $this->assertDatabaseHas('employee_profiles', [
        'employee_id' => $employee->id,
        'nationality' => 'Emirati',
    ]);

    expect(round(EmployeeProfile::query()->where('employee_id', $employee->id)->firstOrFail()->total_experience, 2))
        ->toBe(9.94);
});

test('authenticated users soft delete the HRMS profile and hard delete the Sales CRM employee', function () {
    Storage::fake('public');

    $admin = createHrmsLoginUser('admin');

    $crmUser = SalesCrmUser::query()->create([
        'name' => 'Delete Me',
        'email' => 'delete.me@example.com',
        'password' => 'Password123!',
        'email_verified_at' => now(),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $crmUser->id,
        'emp_num' => 'T-9003',
        'designation' => 'Temp',
        'division' => 'ops',
        'image_url' => 'employees/delete-me.jpg',
        'status' => 1,
        'has_report' => true,
    ]);

    Storage::disk('public')->put('employees/delete-me.jpg', 'employee image');
    Storage::disk('public')->put('signatures/delete-me.png', 'employee signature');

    EmployeeProfile::query()->create([
        'employee_id' => $employee->id,
        'nationality' => 'Indian',
        'signature_path' => 'signatures/delete-me.png',
    ]);

    SalesCrmRoles::assignRoles($crmUser->id, ['salesmanager']);

    $employeeId = $employee->id;
    $userId = $crmUser->id;

    $this->actingAs($admin)
        ->delete(route('employees.destroy', $employee))
        ->assertRedirect(route('employees.index'));

    $deletedProfile = EmployeeProfile::withTrashed()
        ->where('employee_id', $employeeId)
        ->firstOrFail();

    expect(Employee::query()->find($employeeId))->toBeNull()
        ->and(SalesCrmUser::query()->find($userId))->toBeNull()
        ->and(EmployeeProfile::query()->where('employee_id', $employeeId)->exists())->toBeFalse()
        ->and($deletedProfile->trashed())->toBeTrue()
        ->and(SalesCrmRoles::roleNamesForUser($userId))->toBe([]);

    $this->assertDatabaseHas('employee_profiles', [
        'employee_id' => $employeeId,
        'deleted_at' => $deletedProfile->deleted_at,
    ]);

    Storage::disk('public')->assertMissing('employees/delete-me.jpg');
    Storage::disk('public')->assertMissing('signatures/delete-me.png');
});

test('authenticated users can create an employee with image upload, highest education, and visa from', function () {
    Storage::fake('public');

    $admin = createHrmsLoginUser('admin');
    $fakeImage = UploadedFile::fake()->image('avatar.jpg', 200, 200);

    $this->actingAs($admin)
        ->post(route('employees.store'), [
            'name' => 'Upload Employee',
            'email' => 'upload.employee@example.com',
            'password' => 'Password123!',
            'roles' => 'salesmanager',
            'emp_num' => 'T-9999',
            'phone' => '+971500009999',
            'organisation_id' => $this->organisation->id,
            'joining_date' => '2020-01-02',
            'designation' => 'Tech Lead',
            'department_id' => $this->departmentId,
            'division' => 'sd',
            'employment_status' => 'fulltime',
            'status' => 1,
            'image_url' => $fakeImage,
            'highest_education' => 'Secondary School',
            'visa_from' => $this->organisation->org_name,
        ])
        ->assertSessionDoesntHaveErrors()
        ->assertRedirect();

    $employee = Employee::query()->where('emp_num', 'T-9999')->first();
    expect($employee)->not->toBeNull()
        ->and($employee->image_url)->not->toBeNull();

    Storage::disk('public')->assertExists($employee->image_url);

    $profile = EmployeeProfile::query()->where('employee_id', $employee->id)->first();
    expect($profile)->not->toBeNull()
        ->and($profile->highest_education)->toBe('Secondary School')
        ->and($profile->visa_from)->toBe($this->organisation->org_name);
});

test('admin index lists both active and inactive employees while api lists only active employees', function () {
    $admin = createHrmsLoginUser('admin');

    $activeUser = SalesCrmUser::query()->create([
        'name' => 'Active Listing Employee',
        'email' => 'active.listing@example.com',
        'password' => 'Password123!',
    ]);
    $activeEmployee = Employee::query()->create([
        'user_id' => $activeUser->id,
        'organisation_id' => $this->organisation->id,
        'emp_num' => 'T-LIST-ACTIVE',
        'designation' => 'ListingTester',
        'division' => 'ops',
        'department_id' => $this->departmentId,
        'status' => 1,
    ]);

    $inactiveUser = SalesCrmUser::query()->create([
        'name' => 'Inactive Listing Employee',
        'email' => 'inactive.listing@example.com',
        'password' => 'Password123!',
    ]);
    $inactiveEmployee = Employee::query()->create([
        'user_id' => $inactiveUser->id,
        'organisation_id' => $this->organisation->id,
        'emp_num' => 'T-LIST-INACTIVE',
        'designation' => 'ListingTester',
        'division' => 'ops',
        'department_id' => $this->departmentId,
        'status' => 0,
    ]);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employees.index', ['designation' => 'ListingTester']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('employees.total', 2)
            ->where('employees.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === [$activeEmployee->id, $inactiveEmployee->id]));

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employees.index', ['designation' => 'ListingTester', 'status' => 0]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('employees.total', 1)
            ->where('employees.data.0.id', $inactiveEmployee->id));

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employees.index', ['designation' => 'ListingTester', 'status' => 1]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('employees.total', 1)
            ->where('employees.data.0.id', $activeEmployee->id));

    $this->actingAs($activeUser, 'sanctum')
        ->getJson(route('api.v1.employees.index', ['department_id' => $this->departmentId, 'all' => 1, 'status' => 0]))
        ->assertOk()
        ->assertJsonPath('data.employees_count', 1)
        ->assertJsonPath('data.employees.0.id', $activeEmployee->id);
});
