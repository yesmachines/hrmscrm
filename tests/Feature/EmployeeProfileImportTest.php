<?php

use App\Models\EmployeeProfile;
use App\Models\OfficeLocation;
use App\Models\Organisation;
use App\Models\SalesCrm\Division;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutMiddleware(EncryptCookies::class);

    $sales = DB::connection('salescrm');
    $sales->beginTransaction();
    $this->beforeApplicationDestroyed(fn () => $sales->rollBack());
});

function createProfileImportEmployee(string $number, ?string $phone = null): Employee
{
    return Employee::query()->create([
        'emp_num' => $number,
        'phone' => $phone,
        'user_id' => User::factory()->create()->id,
        'designation' => 'Engineer',
        'division' => '',
    ]);
}

function employeeImportDepartment(): string
{
    $name = 'Import '.fake()->uuid();
    $departments = DB::connection('salescrm')->table('departments');
    $departments->insert([
        'id' => (int) $departments->max('id') + 1,
        'name' => $name,
        'code' => fake()->unique()->numerify('IMP####'),
        'status' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $name;
}

function employeeImportOrganisation(): Organisation
{
    return Organisation::query()->create([
        'org_name' => 'Import '.fake()->uuid(),
        'short_name' => fake()->unique()->numerify('IMP####'),
        'status' => 1,
    ]);
}

function employeeImportToken($response): string
{
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    return $query['preview'];
}

function ensureEmployeeImportRole(string $roleName): void
{
    $roleExists = DB::connection('salescrm')
        ->table('roles')
        ->where('name', $roleName)
        ->where('guard_name', 'web')
        ->exists();
    if (! $roleExists) {
        DB::connection('salescrm')->table('roles')->insert([
            'name' => $roleName,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

test('hr previews duplicates and approves the import of only new employees and profile details', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    $existing = createProfileImportEmployee('OLD-'.$suffix, "050 {$suffix}");
    $new = '00'.$suffix;
    $other = 'NEW-'.$suffix;
    $unmatchedDesignation = 'Unmatched-'.$suffix;
    EmployeeProfile::query()->create([
        'employee_id' => $existing->id,
        'personal_email' => 'old@example.com',
    ]);
    $documentTypeCount = DB::table('document_types')->count();

    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\r\n", [
        "\xEF\xBB\xBF\"System Role\",\"EMP ID GENERATED AS PER SYSTEM WITH JOINING DATE ENTRY\",NAME,DEPARTMENT,DESIGNATION,OFFICE MOBILE NUMBER,Work Email,PERSONAL MAIL ID,GENDER,DOB (AS PER PASSPORT),PASS PORT NO,PASS PORT EXPIRY,Visa File No,UID No,EMIRTES ID NO,Free Zone ID Expiry",
        "hr,{$existing->emp_num},Different Name,{$department},Engineer,+971 (50) {$suffix},,new@example.com",
        "hr,ALT-{$suffix},Other Name,{$department},Engineer,0097150{$suffix}",
        "hr,{$new},New Employee,{$department},{$unmatchedDesignation},+971 (55) {$suffix},new-{$suffix}@example.com,personal@example.com,Female,15/06/1990,P-001,01/10/2025,V-001,000123,E-001,22/10/2026",
        "hr,{$other},Another Employee,{$department},{$unmatchedDesignation},0097152{$suffix}",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])
        ->assertSessionDoesntHaveErrors()->assertRedirect();
    $token = employeeImportToken($response);
    expect(Employee::query()->where('emp_num', $new)->exists())->toBeFalse();
    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 2)
            ->where('preview.valid.0.number', $new)->has('preview.errors', 2)
            ->has('preview.warnings', 2)
            ->where('preview.warnings.0.row', 4)
            ->where('preview.warnings.0.number', $new)
            ->where('preview.warnings.0.column', 'Designation')
            ->where('preview.warnings.0.reason', 'No matching designation was found for this department; the designation will be left blank.')
            ->where('preview.errors.1.message', 'Office mobile number is already in use.'));
    $report = $this->get(route('employees.import.errors', ['token' => $token]))->assertDownload('employee_import_errors.csv');
    expect($report->streamedContent())->toContain("ALT-{$suffix}", 'Office mobile number is already in use.');

    $this->post(route('employees.import.confirm'), ['token' => $token])->assertSessionDoesntHaveErrors()->assertRedirect(route('employees.index'));
    $employee = Employee::query()->where('emp_num', $new)->sole();
    $user = $employee->user()->sole();
    expect($employee->phone)->toBe("+97155{$suffix}")
        ->and($employee->designation)->toBe('')
        ->and($employee->designation_id)->toBeNull()
        ->and($employee->organisation_id)->toBe($organisation->id)
        ->and($employee->office_location_id)->toBeNull()
        ->and($employee->status)->toBe(1)
        ->and($employee->employment_status)->toBe('fulltime')
        ->and($user->email)->toBe("new-{$suffix}@example.com")
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->roleNames())->toBe(['hr'])
        ->and(password_verify('123456789', $user->password))->toBeFalse()
        ->and(Employee::query()->where('emp_num', $other)->sole()->user()->sole()->email)->toEndWith('@example.invalid')
        ->and(Employee::query()->where('emp_num', 'ALT-'.$suffix)->exists())->toBeFalse();

    $this->assertDatabaseHas('employee_profiles', ['employee_id' => $existing->id, 'personal_email' => 'old@example.com'])
        ->assertDatabaseHas('employee_profiles', ['employee_id' => $employee->id, 'personal_email' => 'personal@example.com', 'dob_passport' => '1990-06-15'])
        ->assertDatabaseMissing('employee_documents', ['employee_id' => $employee->id]);
    expect(DB::table('document_types')->count())->toBe($documentTypeCount);
});

test('import matches the new profile fields and defaults location employment status and active status', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    ensureEmployeeImportRole('stores');
    ensureEmployeeImportRole('marketing');
    $country = DB::connection('salescrm')->table('countries')->where('status', 1)->first(['id', 'name']);
    $religion = collect(config('params.leave_type.religion_options', []))->first();
    expect($country)->not->toBeNull()->and($religion)->not->toBeNull();

    $divisionCode = "IMP{$suffix}";
    $divisionName = "Import Division {$suffix}";
    $divisionTable = DB::connection('salescrm')->table('divisions');
    $divisionTable->insert([
        'id' => (int) $divisionTable->max('id') + 1,
        'name' => $divisionName,
        'code' => $divisionCode,
        'status' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $division = Division::query()->where('code', $divisionCode)->sole();

    $secondLocation = OfficeLocation::query()->create([
        'organisation_id' => $organisation->id,
        'office_name' => "B Import {$suffix}",
        'country_id' => $country->id,
        'city' => 'Second City',
        'address' => 'Second Address',
        'status' => 1,
    ]);
    $firstLocation = OfficeLocation::query()->create([
        'organisation_id' => $organisation->id,
        'office_name' => "A Import {$suffix}",
        'country_id' => $country->id,
        'city' => 'First City',
        'address' => 'First Address',
        'status' => 1,
    ]);

    $firstNumber = "NEW-{$suffix}-1";
    $secondNumber = "NEW-{$suffix}-2";
    $defaultRoleNumber = "NEW-{$suffix}-3";
    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\r\n", [
        'System Role,Employee Number,Name,Department,Designation,Office Mobile Number,Division,Office Location,Religion,Home Country,Employment Status',
        "stores,{$firstNumber},First Person,{$department},Engineer,+97150{$suffix},{$division->name},,".mb_strtoupper($religion).",{$country->name},Part Time",
        "marketing,{$secondNumber},Second Person,{$department},Engineer,+97152{$suffix},{$division->code},{$secondLocation->office_name},,,",
        ",{$defaultRoleNumber},Default Role Person,{$department},Engineer,+97154{$suffix},,,,,,",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])
        ->assertSessionDoesntHaveErrors()->assertRedirect();
    $token = employeeImportToken($response);
    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 3));
    $this->post(route('employees.import.confirm'), ['token' => $token])
        ->assertSessionDoesntHaveErrors()->assertRedirect(route('employees.index'));

    $firstEmployee = Employee::query()->where('emp_num', $firstNumber)->sole();
    $secondEmployee = Employee::query()->where('emp_num', $secondNumber)->sole();
    $defaultRoleEmployee = Employee::query()->where('emp_num', $defaultRoleNumber)->sole();
    $firstProfile = EmployeeProfile::query()->where('employee_id', $firstEmployee->id)->sole();
    expect($firstEmployee->office_location_id)->toBe($firstLocation->id)
        ->and($firstEmployee->division)->toBe(mb_strtolower($division->code))
        ->and($firstEmployee->employment_status)->toBe('parttime')
        ->and($firstEmployee->status)->toBe(1)
        ->and($secondEmployee->office_location_id)->toBe($secondLocation->id)
        ->and($secondEmployee->employment_status)->toBe('fulltime')
        ->and($secondEmployee->status)->toBe(1)
        ->and($firstEmployee->user()->sole()->roleNames())->toBe(['stores'])
        ->and($secondEmployee->user()->sole()->roleNames())->toBe(['marketing'])
        ->and($defaultRoleEmployee->user()->sole()->roleNames())->toBe(['stores'])
        ->and($firstProfile->religion)->toBe($religion)
        ->and($firstProfile->home_country)->toBe((int) $country->id);
});

test('preview rejects duplicate phones in the file and rechecks pending rows before confirmation', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    ensureEmployeeImportRole('stores');
    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\n", [
        'System Role,Employee Number,Name,Department,Designation,Office Mobile Number',
        "hr,P1-{$suffix},New Person,{$department},Engineer,+97152{$suffix}",
        "hr,P2-{$suffix},New Person,{$department},Engineer,0097152{$suffix}",
        "hr,P3-{$suffix},New Person,{$department},Engineer,+97156{$suffix}",
        "hr,P4-{$suffix},New Person,{$department},Engineer,050{$suffix}",
        ",P5-{$suffix},New Person,{$department},Engineer,+97157{$suffix}",
    ]));
    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])->assertRedirect();
    $token = employeeImportToken($response);
    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 2)->has('preview.errors', 3)
            ->where('preview.errors.0.message', 'Office mobile number appears more than once in this file.')
            ->where('preview.valid.1.number', 'P5-'.$suffix));
    createProfileImportEmployee('BLOCK-'.$suffix, "056 {$suffix}");
    $this->post(route('employees.import.confirm'), ['token' => $token])->assertSessionHasErrors(['file']);
    expect(Employee::query()->where('emp_num', 'P3-'.$suffix)->exists())->toBeFalse();
});

test('only admin and hr can access the import and the client template keeps its order without sample data', function () {
    $this->get(route('employees.import.create'))->assertRedirect(route('login'));
    $this->actingAs(createHrmsLoginUser('finance'))
        ->get(route('employees.import.template'))
        ->assertForbidden();
    $this->post(route('employees.import.store'))->assertForbidden();

    $this->actingAs(createHrmsLoginUser('admin'))
        ->withoutVite()
        ->get(route('employees.import.create'))
        ->assertInertia(fn ($page) => $page->component('employees/import')
            ->has('organisations')->has('roles'));

    $organisation = employeeImportOrganisation();
    $response = $this->get(route('employees.import.template'))->assertDownload('employee_profile_import_template.csv');
    expect($response->getContent())
        ->toStartWith('ID Card No,Employee Number,Original Hire Date,Name,')
        ->toContain('Work Email', 'Division', 'Office Location', 'Religion', 'Home Country', 'System Role')
        ->not->toContain('Company Name')
        ->not->toContain(
            'Salutation',
            'Password',
            'Sample Employee',
            'YOUR_EMPLOYEE_NUMBER',
            'Passport Expiry',
            'Passport No',
            'Visa File No',
            'UID No',
            'Visa Expiry',
            'Emirates ID No',
            'Emirates ID Expiry',
            'Free Zone ID Expiry',
        );

    expect(substr_count(trim($response->getContent()), "\r\n"))->toBe(0);
    $this->post(route('employees.import.store'), [
        'file' => UploadedFile::fake()->createWithContent('profiles.csv', $response->getContent()),
        'organisation_id' => $organisation->id,
    ])->assertSessionHasErrors(['file']);
    expect(session('errors')->first('file'))->toContain('Add at least one employee row');
});

test('the downloadable employee Excel template has rewards styling and accepts data rows', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    $number = '00'.$suffix;
    $this->actingAs($hr)->withoutVite();

    $template = $this->get(route('employees.import.template', ['format' => 'xls']))
        ->assertDownload('employee_profile_import_template.xls')
        ->getContent();

    preg_match_all('/<Column ss:Width="(\d+)" ss:AutoFitWidth="0"\/>/', $template, $columnMatches);

    expect($template)
        ->toContain(
            'ss:Color="#10B981"',
            'ss:Color="#FFFFFF"',
            'ss:Bold="1"',
            'ss:Horizontal="Center" ss:Vertical="Center" ss:WrapText="1"',
            'ss:StyleID="HeaderStyle"',
            '<Row ss:Height="72">',
        );
    expect($columnMatches[1])->toHaveCount(35);
    expect(max(array_map('intval', $columnMatches[1])))->toBeLessThanOrEqual(165);
    expect($template)->not->toContain(
        'Sample Employee',
        'YOUR_EMPLOYEE_NUMBER',
        'Passport Expiry',
        'Passport No',
        'Visa File No',
        'UID No',
        'Visa Expiry',
        'Emirates ID No',
        'Emirates ID Expiry',
        'Free Zone ID Expiry',
    );

    $this->post(route('employees.import.store'), [
        'file' => UploadedFile::fake()->createWithContent('profiles.xls', $template),
        'organisation_id' => $organisation->id,
    ])->assertSessionHasErrors(['file']);
    expect(session('errors')->first('file'))->toContain('Add at least one employee row');

    $row = '<Row ss:Height="20">'
        .'<Cell ss:Index="2"><Data ss:Type="String">'.$number.'</Data></Cell>'
        .'<Cell ss:Index="4"><Data ss:Type="String">New Employee</Data></Cell>'
        .'<Cell ss:Index="8"><Data ss:Type="String">'.$department.'</Data></Cell>'
        .'<Cell><Data ss:Type="String">Engineer</Data></Cell>'
        .'<Cell ss:Index="15"><Data ss:Type="String">profile@example.com</Data></Cell>'
        .'<Cell ss:Index="17"><Data ss:Type="String">+97155'.$suffix.'</Data></Cell>'
        .'<Cell ss:Index="35"><Data ss:Type="String">hr</Data></Cell>'
        .'</Row>';
    $sheet = str_replace('</Table>', $row.'</Table>', $template);

    $response = $this->post(route('employees.import.store'), [
        'file' => UploadedFile::fake()->createWithContent('profiles.xls', $sheet),
        'organisation_id' => $organisation->id,
    ])->assertSessionDoesntHaveErrors()->assertRedirect();
    $token = employeeImportToken($response);
    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->where('preview.valid.0.row', 2));
    $this->post(route('employees.import.confirm'), ['token' => $token])->assertSessionDoesntHaveErrors()->assertRedirect(route('employees.index'));

    $this->assertDatabaseHas('employee_profiles', [
        'employee_id' => Employee::query()->where('emp_num', $number)->sole()->id,
        'personal_email' => 'profile@example.com',
    ]);
});
