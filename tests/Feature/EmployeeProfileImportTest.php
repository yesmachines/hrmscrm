<?php

use App\Models\Designation;
use App\Models\EmployeeProfile;
use App\Models\OfficeLocation;
use App\Models\Organisation;
use App\Models\SalesCrm\Division;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use App\Support\Xlsx;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutMiddleware(EncryptCookies::class);
    Storage::fake('local');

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

function employeeNameImportToken($response): string
{
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    return $query['name_preview'];
}

/**
 * @return array<string, mixed>
 */
function employeeImportLogFile(): array
{
    $files = Storage::disk('local')->files('employee-import-logs');
    expect($files)->toHaveCount(1);

    return json_decode(Storage::disk('local')->get($files[0]), true, flags: JSON_THROW_ON_ERROR);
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

test('employee import requires the original hire date', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    ensureEmployeeImportRole('stores');
    $suffix = random_int(1000000, 9999999);
    $number = 'MISSING-DATE-'.$suffix;

    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\n", [
        'ID CARD NO,Name,Department,Designation,Office Mobile Number',
        "{$number},New Employee,{$department},Engineer,+97150{$suffix}",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])
        ->assertRedirect();
    $token = employeeImportToken($response);

    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 0)
            ->has('preview.errors', 1)
            ->where('preview.errors.0.message', 'The Original Hire Date field is required.'));
});

test('hr can preview employee profiles from an xlsx workbook', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    ensureEmployeeImportRole('stores');
    $suffix = random_int(1000000, 9999999);
    $file = UploadedFile::fake()->createWithContent('employees.xlsx', Xlsx::write('Employees', [
        ['ID CARD NO', 'Original Hire Date', 'Name', 'Department', 'Designation', 'Office Mobile Number'],
        ['XLSX-'.$suffix, '01/01/2020', 'XLSX Employee', $department, 'Engineer', '+97150'.$suffix],
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])
        ->assertSessionDoesntHaveErrors()
        ->assertRedirect();
    $token = employeeImportToken($response);

    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 1)
            ->where('preview.valid.0.number', 'XLSX-'.$suffix));
});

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
        "\xEF\xBB\xBF\"System Role\",\"Original Hire Date\",\"EMP ID GENERATED AS PER SYSTEM WITH JOINING DATE ENTRY\",NAME,DEPARTMENT,DESIGNATION,OFFICE MOBILE NUMBER,Work Email,PERSONAL MAIL ID,GENDER,DOB (AS PER PASSPORT),PASS PORT NO,PASS PORT EXPIRY,Visa File No,UID No,EMIRTES ID NO,Free Zone ID Expiry",
        "hr,01/01/2020,{$existing->emp_num},Different Name,{$department},Engineer,+971 (50) {$suffix},,new@example.com",
        "hr,01/01/2020,ALT-{$suffix},Other Name,{$department},Engineer,0097150{$suffix}",
        "hr,01/01/2020,{$new},New Employee,{$department},{$unmatchedDesignation},+971 (55) {$suffix},new-{$suffix}@example.com,personal@example.com,Female,15/06/1990,P-001,01/10/2025,V-001,000123,E-001,22/10/2026",
        "hr,01/01/2020,{$other},Another Employee,{$department},{$unmatchedDesignation},0097152{$suffix}",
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
        ->and($employee->employee_code)->toBe($organisation->short_name.'001')
        ->and(Employee::query()->where('emp_num', $other)->sole()->employee_code)->toBe($organisation->short_name.'002')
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
        'System Role,Employee Reference Number,Original Hire Date,Name,Department,Designation,Office Mobile Number,Division,Office Location,Religion,Home Country,Employment Status,Highest Educational Qualification,Visa Unit,Nationality,Address in UAE,Emergency Contact Person,UAE Emergency Contact Relationship with Employee,Address in Home Country,Home Country Emergency Contact Person Name,Home Country Emergency Contact Relationship with Employee',
        "stores,{$firstNumber},01/01/2020,FIRST PERSON,{$department},Engineer,+97150{$suffix},{$division->name},,".mb_strtoupper($religion).",{$country->name},Part Time,SECONDARY SCHOOL,EXTERNAL VISA UNIT,EMIRATI,BUILDING 4 DUBAI,MAYA SMITH,SISTER,MUMBAI INDIA,RAJ SMITH,BROTHER",
        "marketing,{$secondNumber},02/01/2020,Second Person,{$department},Engineer,+97152{$suffix},{$division->code},{$secondLocation->office_name},,,,,",
        ",{$defaultRoleNumber},03/01/2020,Default Role Person,{$department},Engineer,+97154{$suffix},,,,,,,",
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
        ->and($firstEmployee->user()->sole()->name)->toBe('First Person')
        ->and($secondEmployee->office_location_id)->toBe($secondLocation->id)
        ->and($secondEmployee->employment_status)->toBe('fulltime')
        ->and($secondEmployee->status)->toBe(1)
        ->and($firstEmployee->user()->sole()->roleNames())->toBe(['stores'])
        ->and($secondEmployee->user()->sole()->roleNames())->toBe(['marketing'])
        ->and($defaultRoleEmployee->user()->sole()->roleNames())->toBe(['stores'])
        ->and($firstProfile->religion)->toBe($religion)
        ->and($firstProfile->home_country)->toBe((int) $country->id)
        ->and($firstProfile->highest_education)->toBe('Secondary School')
        ->and($firstProfile->visa_from)->toBe('External Visa Unit')
        ->and($firstProfile->nationality)->toBe('Emirati')
        ->and($firstProfile->address_uae)->toBe('Building 4 Dubai')
        ->and($firstProfile->emergency_contact_name)->toBe('Maya Smith')
        ->and($firstProfile->emergency_relation)->toBe('Sister')
        ->and($firstProfile->address_home)->toBe('Mumbai India')
        ->and($firstProfile->home_emergency_name)->toBe('Raj Smith')
        ->and($firstProfile->home_emergency_relation)->toBe('Brother');
});

test('preview rejects duplicate phones in the file and rechecks pending rows before confirmation', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    ensureEmployeeImportRole('stores');
    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\n", [
        'System Role,Employee Reference Number,Original Hire Date,Name,Department,Designation,Office Mobile Number',
        "hr,P1-{$suffix},01/01/2020,New Person,{$department},Engineer,+97152{$suffix}",
        "hr,P2-{$suffix},01/01/2020,New Person,{$department},Engineer,0097152{$suffix}",
        "hr,P3-{$suffix},01/01/2020,New Person,{$department},Engineer,+97156{$suffix}",
        "hr,P4-{$suffix},01/01/2020,New Person,{$department},Engineer,050{$suffix}",
        ",P5-{$suffix},01/01/2020,New Person,{$department},Engineer,+97157{$suffix}",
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
    expect(employeeImportLogFile()['errors'])->toHaveCount(3);
    createProfileImportEmployee('BLOCK-'.$suffix, "056 {$suffix}");
    $this->post(route('employees.import.confirm'), ['token' => $token])->assertSessionHasErrors(['file']);
    $log = employeeImportLogFile();
    expect(Employee::query()->where('emp_num', 'P3-'.$suffix)->exists())->toBeFalse()
        ->and($log['status'])->toBe('failed')
        ->and(collect($log['errors'])->pluck('field'))->toContain('file');
});

test('employee import allows a phone number that only belongs to an inactive employee', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    ensureEmployeeImportRole('stores');
    $inactiveEmployee = createProfileImportEmployee("INACTIVE-{$suffix}", "050 {$suffix}");
    $inactiveEmployee->update(['status' => 0]);

    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\n", [
        'System Role,Employee Reference Number,Original Hire Date,Name,Department,Designation,Office Mobile Number',
        "stores,NEW-{$suffix},01/01/2020,New Employee,{$department},Engineer,+97150{$suffix}",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])->assertSessionDoesntHaveErrors()->assertRedirect();
    $token = employeeImportToken($response);

    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 1)->has('preview.errors', 0));
    $this->post(route('employees.import.confirm'), ['token' => $token])
        ->assertSessionDoesntHaveErrors()->assertRedirect(route('employees.index'));

    expect(Employee::query()->where('emp_num', "NEW-{$suffix}")->sole()->phone)->toBe("+97150{$suffix}")
        ->and($inactiveEmployee->fresh()->status)->toBe(0);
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
    $headers = str_getcsv(trim($response->getContent()));

    expect($headers)->toBe([
        'ID CARD NO',
        'Original Hire Date',
        'Name',
        'Gender',
        'DOB (as per Passport)',
        'Division',
        'Department',
        'Designation',
        'Employment Status',
        'Marital Status',
        'Highest Educational Qualification',
        'Nationality',
        'Years of Experience',
        'Personal Mail ID',
        'Home Country Mobile Number',
        'Office Mobile Number',
        'Personal Mobile Number (UAE)',
        'Address in UAE',
        'Address in Home Country',
        'Blood Group',
        'Emergency Contact Person',
        'UAE Emergency Contact Relationship with Employee',
        'Emergency Contact Number UAE',
        'Home Country Emergency Contact Person Name',
        'Home Country Emergency Contact Relationship with Employee',
        'Home Country Emergency Contact Person Contact Number (Regional Code)',
        'Personal DOB',
        'Visa Unit',
        'Under Visa/Work Permit',
        'Work Email',
        'Office Location',
        'Religion',
        'Home Country',
        'System Role',
    ]);

    expect($response->getContent())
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
    expect($columnMatches[1])->toHaveCount(34);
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
        .'<Cell><Data ss:Type="String">'.$number.'</Data></Cell>'
        .'<Cell ss:Index="2"><Data ss:Type="String">01/01/2020</Data></Cell>'
        .'<Cell><Data ss:Type="String">New Employee</Data></Cell>'
        .'<Cell ss:Index="7"><Data ss:Type="String">'.$department.'</Data></Cell>'
        .'<Cell><Data ss:Type="String">Engineer</Data></Cell>'
        .'<Cell ss:Index="14"><Data ss:Type="String">profile@example.com</Data></Cell>'
        .'<Cell ss:Index="16"><Data ss:Type="String">+97155'.$suffix.'</Data></Cell>'
        .'<Cell ss:Index="34"><Data ss:Type="String">hr</Data></Cell>'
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

test('existing employee row updates allowed employment and profile fields while protecting identity fields', function () {
    $hr = createHrmsLoginUser('hr');
    $deptAName = employeeImportDepartment();
    $deptBName = employeeImportDepartment();
    $orgA = employeeImportOrganisation();
    $orgB = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);

    $deptAId = DB::connection('salescrm')->table('departments')->where('name', $deptAName)->value('id');
    $deptBId = DB::connection('salescrm')->table('departments')->where('name', $deptBName)->value('id');

    $designationA = Designation::query()->create([
        'department_id' => $deptAId,
        'title' => "Designation A {$suffix}",
        'shortcode' => "DA{$suffix}",
        'status' => 1,
    ]);
    $designationB = Designation::query()->create([
        'department_id' => $deptBId,
        'title' => "Designation B {$suffix}",
        'shortcode' => "DB{$suffix}",
        'status' => 1,
    ]);

    $country = DB::connection('salescrm')->table('countries')->where('status', 1)->first(['id', 'name']);

    $locationA = OfficeLocation::query()->create([
        'organisation_id' => $orgA->id,
        'office_name' => "Location A {$suffix}",
        'country_id' => $country->id,
        'city' => 'City A',
        'address' => 'Address A',
        'status' => 1,
    ]);
    $locationB = OfficeLocation::query()->create([
        'organisation_id' => $orgB->id,
        'office_name' => "Location B {$suffix}",
        'country_id' => $country->id,
        'city' => 'City B',
        'address' => 'Address B',
        'status' => 1,
    ]);

    $divisionCode = "NEWDIV{$suffix}";
    $divisionTable = DB::connection('salescrm')->table('divisions');
    $divisionTable->insert([
        'id' => (int) $divisionTable->max('id') + 1,
        'name' => "New Division {$suffix}",
        'code' => $divisionCode,
        'status' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $existingUser = User::query()->create([
        'name' => 'Existing Employee',
        'email' => "existing.{$suffix}@example.com",
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    $existing = Employee::query()->create([
        'user_id' => $existingUser->id,
        'emp_num' => "UPD-{$suffix}",
        'phone' => "+97150{$suffix}",
        'designation' => $designationA->title,
        'designation_id' => $designationA->id,
        'department_id' => $deptAId,
        'division' => 'olddiv',
        'employment_status' => 'fulltime',
        'organisation_id' => $orgA->id,
        'office_location_id' => $locationA->id,
        'joining_date' => '2020-01-01',
        'status' => 1,
    ]);
    EmployeeProfile::query()->create([
        'employee_id' => $existing->id,
        'nationality' => 'Indian',
        'gender' => 'M',
        'visa_from' => $orgA->org_name,
    ]);

    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\r\n", [
        'Employee Reference Number,Original Hire Date,Name,Department,Designation,Office Mobile Number,Employment Status,Division,Office Location,Nationality,Blood Group,Address in UAE',
        "{$existing->emp_num},01/01/2020,EXISTING EMPLOYEE,{$deptBName},{$designationB->title},+97150{$suffix},Part Time,{$divisionCode},{$locationB->office_name},EMIRATI,O+,VILLA 12 ABU DHABI",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $orgB->id,
        ])->assertSessionDoesntHaveErrors()->assertRedirect();
    $token = employeeImportToken($response);

    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 1)
            ->where('preview.valid.0.action', 'update')
            ->where('preview.valid.0.number', $existing->emp_num));

    $this->post(route('employees.import.confirm'), ['token' => $token])
        ->assertSessionDoesntHaveErrors()->assertRedirect(route('employees.index'));

    $updated = $existing->fresh(['user']);
    expect($updated->department_id)->toBe($deptBId)
        ->and($updated->designation_id)->toBe($designationB->id)
        ->and($updated->designation)->toBe($designationB->title)
        ->and($updated->employment_status)->toBe('parttime')
        ->and($updated->division)->toBe(mb_strtolower($divisionCode))
        ->and($updated->organisation_id)->toBe($orgB->id)
        ->and($updated->office_location_id)->toBe($locationB->id)
        ->and($updated->phone)->toBe("+97150{$suffix}")
        ->and($updated->joining_date->format('Y-m-d'))->toBe('2020-01-01')
        ->and($updated->status)->toBe(1)
        ->and($updated->user->name)->toBe('Existing Employee')
        ->and($updated->user->email)->toBe($existingUser->email);

    $profile = EmployeeProfile::query()->where('employee_id', $existing->id)->sole();
    expect($profile->nationality)->toBe('Emirati')
        ->and($profile->blood_group)->toBe('O+')
        ->and($profile->gender)->toBe('M')
        ->and($profile->address_uae)->toBe('Villa 12 Abu Dhabi')
        ->and($profile->visa_from)->toBe($orgA->org_name);

    $log = employeeImportLogFile();
    expect($log['records'][0]['action'])->toBe('updated')
        ->and($log['records'][0]['employee_number'])->toBe($existing->emp_num)
        ->and($log['records'][0]['employee_name'])->toBe('Existing Employee')
        ->and($log['records'][0]['changes']['Department'])->toMatchArray(['old' => $deptAName, 'new' => $deptBName])
        ->and($log['records'][0]['changes']['Designation'])->toMatchArray(['old' => $designationA->title, 'new' => $designationB->title])
        ->and($log['records'][0]['changes']['Employment Status'])->toMatchArray(['old' => 'fulltime', 'new' => 'parttime'])
        ->and($log['records'][0]['changes']['Nationality'])->toMatchArray(['old' => 'Indian', 'new' => 'Emirati'])
        ->and($log['records'][0]['changes']['Blood Group'])->toMatchArray(['old' => null, 'new' => 'O+'])
        ->and($log['records'][0]['changes'])->not->toHaveKey('Gender')
        ->and($log['status'])->toBe('completed')
        ->and($log['actor']['id'])->toBe($hr->id);
});

test('existing employee row fills a missing original hire date', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    $existing = createProfileImportEmployee("NULL-DATE-{$suffix}", "+97150{$suffix}");
    $name = $existing->user->name;

    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\r\n", [
        'Employee Reference Number,Original Hire Date,Name,Department,Designation,Office Mobile Number',
        "{$existing->emp_num},01/01/2020,{$name},{$department},Engineer,{$existing->phone}",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])->assertSessionDoesntHaveErrors()->assertRedirect();
    $token = employeeImportToken($response);

    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 1)
            ->where('preview.valid.0.action', 'update'));
    $this->post(route('employees.import.confirm'), ['token' => $token])
        ->assertSessionDoesntHaveErrors()->assertRedirect(route('employees.index'));

    expect($existing->fresh()->joining_date?->format('Y-m-d'))->toBe('2020-01-01')
        ->and(employeeImportLogFile()['records'][0]['changes']['Original Hire Date'])
        ->toMatchArray(['old' => null, 'new' => '2020-01-01']);
});

test('existing employee row is blocked when a saved original hire date differs', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    $existing = createProfileImportEmployee("DIFFERENT-DATE-{$suffix}", "+97150{$suffix}");
    $existing->update(['joining_date' => '2020-01-01']);
    $name = $existing->user->name;

    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\r\n", [
        'Employee Reference Number,Original Hire Date,Name,Department,Designation,Office Mobile Number',
        "{$existing->emp_num},02/01/2020,{$name},{$department},Engineer,{$existing->phone}",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])->assertSessionDoesntHaveErrors()->assertRedirect();
    $token = employeeImportToken($response);

    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 0)
            ->has('preview.errors', 1)
            ->where('preview.errors.0.message', 'Original Hire Date cannot be changed for an existing employee.'));

    expect($existing->fresh()->joining_date?->format('Y-m-d'))->toBe('2020-01-01');
});

test('existing employee import ignores a different name and keeps the live name unchanged', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    $existing = Employee::query()->create([
        'emp_num' => "PROT-{$suffix}",
        'phone' => "+97150{$suffix}",
        'user_id' => User::factory()->create()->id,
        'designation' => 'Engineer',
        'division' => '',
        'joining_date' => '2020-01-01',
    ]);
    $liveName = $existing->user->name;

    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\r\n", [
        'Employee Reference Number,Original Hire Date,Name,Department,Designation,Office Mobile Number',
        "{$existing->emp_num},01/01/2020,A Different Name,{$department},Engineer,+97150{$suffix}",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])->assertSessionDoesntHaveErrors()->assertRedirect();
    $token = employeeImportToken($response);

    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 1)
            ->where('preview.valid.0.action', 'update')
            ->has('preview.errors', 0));

    $this->post(route('employees.import.confirm'), ['token' => $token])
        ->assertSessionDoesntHaveErrors()->assertRedirect(route('employees.index'));

    expect($existing->fresh()->designation)->toBe('Engineer')
        ->and($existing->fresh()->user->name)->toBe($liveName)
        ->and(employeeImportLogFile()['records'][0]['employee_name'])->toBe($liveName);
});

test('hr can preview and confirm a temporary name-only xlsx import', function () {
    $hr = createHrmsLoginUser('hr');
    $suffix = random_int(1000000, 9999999);
    $user = User::factory()->create(['name' => 'Old Employee Name']);
    $existing = Employee::query()->create([
        'emp_num' => "NAME-{$suffix}",
        'phone' => "+97150{$suffix}",
        'user_id' => $user->id,
        'designation' => 'Engineer',
        'division' => 'IS',
    ]);
    $originalEmployee = $existing->fresh()->getAttributes();
    $originalUser = $user->fresh()->getAttributes();
    $file = UploadedFile::fake()->createWithContent('employee-names.xlsx', Xlsx::write('Names', [
        ['ID CARD NO', 'Office Mobile Number', 'Name', 'Department'],
        [$existing->emp_num, "00971 50 {$suffix}", 'UPDATED EMPLOYEE NAME', 'Unrelated Department'],
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.names.store'), ['file' => $file])
        ->assertSessionDoesntHaveErrors()
        ->assertRedirect();
    $token = employeeNameImportToken($response);

    $this->get(route('employees.import.create', ['name_preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('namePreview.valid', 1)
            ->where('namePreview.valid.0.current_name', 'Old Employee Name')
            ->where('namePreview.valid.0.name', 'Updated Employee Name')
            ->where('namePreview.valid.0.action', 'update')
            ->has('namePreview.errors', 0));

    $this->post(route('employees.import.names.confirm'), ['token' => $token])
        ->assertSessionDoesntHaveErrors()
        ->assertRedirect(route('employees.index'));

    expect($user->fresh()->getAttributes())->toBe([...$originalUser, 'name' => 'Updated Employee Name'])
        ->and($existing->fresh()->getAttributes())->toBe($originalEmployee)
        ->and(employeeImportLogFile()['records'][0]['changes']['Name']['new'])->toBe('Updated Employee Name');
});

test('temporary name import previews unmatched IDs, mismatched mobiles and missing mobiles', function () {
    $hr = createHrmsLoginUser('hr');
    $suffix = random_int(1000000, 9999999);
    $existing = createProfileImportEmployee("MATCH-{$suffix}", "+97150{$suffix}");
    $other = createProfileImportEmployee("OTHER-{$suffix}", "+97151{$suffix}");
    $file = UploadedFile::fake()->createWithContent('employee-names.csv', implode("\r\n", [
        'ID CARD NO,Office Mobile Number,Name',
        "UNKNOWN-{$suffix},+97150{$suffix},New Name",
        "{$existing->emp_num},+97151{$suffix},New Name",
        "{$other->emp_num},,New Name",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.names.store'), ['file' => $file])
        ->assertSessionDoesntHaveErrors()
        ->assertRedirect();
    $token = employeeNameImportToken($response);

    $this->get(route('employees.import.create', ['name_preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('namePreview.valid', 0)
            ->where('namePreview.errors.0.message', 'Employee number was not found.')
            ->where('namePreview.errors.1.message', 'Office mobile number does not match this employee number.')
            ->where('namePreview.errors.2.message', 'The Office Mobile Number field is required.'));

    $this->actingAs(createHrmsLoginUser('finance'))
        ->post(route('employees.import.names.store'))
        ->assertForbidden();
});

test('temporary name import blocks confirmation when the name or mobile changes after preview', function (string $field) {
    $hr = createHrmsLoginUser('hr');
    $suffix = random_int(1000000, 9999999);
    $user = User::factory()->create(['name' => 'Original Employee Name']);
    $existing = Employee::query()->create([
        'emp_num' => "STALE-NAME-{$suffix}",
        'phone' => "+97150{$suffix}",
        'user_id' => $user->id,
        'designation' => 'Engineer',
        'division' => 'IS',
    ]);
    $file = UploadedFile::fake()->createWithContent('employee-names.csv', implode("\r\n", [
        'ID CARD NO,Office Mobile Number,Name',
        "{$existing->emp_num},+97150{$suffix},Imported Employee Name",
    ]));
    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.names.store'), ['file' => $file])
        ->assertSessionDoesntHaveErrors()
        ->assertRedirect();
    $token = employeeNameImportToken($response);
    if ($field === 'name') {
        $user->update(['name' => 'Manually Updated Name']);
    } else {
        $existing->update(['phone' => "+97151{$suffix}"]);
    }

    $this->post(route('employees.import.names.confirm'), ['token' => $token])
        ->assertSessionHasErrors(['file' => 'Row 2: Employee data changed after the preview. Upload the file again.']);

    expect($user->fresh()->name)->toBe($field === 'name' ? 'Manually Updated Name' : 'Original Employee Name');
})->with(['name', 'phone']);

test('existing employee row is blocked when the office mobile number belongs to a different employee', function () {
    $hr = createHrmsLoginUser('hr');
    $department = employeeImportDepartment();
    $organisation = employeeImportOrganisation();
    $suffix = random_int(1000000, 9999999);
    $existing = createProfileImportEmployee("SELF-{$suffix}", "+97150{$suffix}");
    $other = createProfileImportEmployee("OTHER-{$suffix}", "+97151{$suffix}");
    $existing->update(['status' => 1]);
    $other->update(['status' => 1]);

    $file = UploadedFile::fake()->createWithContent('employees.csv', implode("\r\n", [
        'Employee Reference Number,Original Hire Date,Name,Department,Designation,Office Mobile Number',
        "{$existing->emp_num},01/01/2020,{$existing->user->name},{$department},Engineer,+97151{$suffix}",
    ]));

    $response = $this->actingAs($hr)->withoutVite()
        ->post(route('employees.import.store'), [
            'file' => $file,
            'organisation_id' => $organisation->id,
        ])->assertSessionDoesntHaveErrors()->assertRedirect();
    $token = employeeImportToken($response);

    $this->get(route('employees.import.create', ['preview' => $token]))
        ->assertInertia(fn ($page) => $page->has('preview.valid', 0)
            ->has('preview.errors', 1)
            ->where('preview.errors.0.message', fn (string $message): bool => str_contains($message, 'Office mobile number is already in use.')));

    expect($existing->fresh()->phone)->toBe("+97150{$suffix}")
        ->and($other->fresh()->phone)->toBe("+97151{$suffix}");
});

test('employee import history page is searchable by employee number or name and restricted to hr and admin', function () {
    $hr = createHrmsLoginUser('hr');
    $this->actingAs(createHrmsLoginUser('finance'))
        ->get(route('employees.import.logs'))
        ->assertForbidden();

    $suffix = random_int(1000000, 9999999);
    $batchA = (string) Str::uuid();
    $batchB = (string) Str::uuid();
    $baseLog = [
        'status' => 'completed',
        'file_name' => 'employees.csv',
        'started_at' => now()->toIso8601String(),
        'completed_at' => now()->toIso8601String(),
        'actor' => ['id' => $hr->id, 'name' => $hr->name],
        'summary' => ['created' => 1, 'updated' => 0, 'warning_count' => 0],
        'errors' => [],
        'warnings' => [],
    ];
    Storage::disk('local')->put('employee-import-logs/'.$batchA.'.json', json_encode([
        ...$baseLog,
        'batch_id' => $batchA,
        'records' => [[
            'employee_number' => "LOG-A-{$suffix}",
            'employee_name' => 'Searchable Alpha',
            'action' => 'created',
            'changes' => [],
        ]],
    ], JSON_THROW_ON_ERROR));
    Storage::disk('local')->put('employee-import-logs/'.$batchB.'.json', json_encode([
        ...$baseLog,
        'batch_id' => $batchB,
        'records' => [[
            'employee_number' => "LOG-B-{$suffix}",
            'employee_name' => 'Different Beta',
            'action' => 'updated',
            'changes' => ['Department' => ['old' => 'Old', 'new' => 'New']],
        ]],
    ], JSON_THROW_ON_ERROR));

    $this->actingAs($hr)
        ->get(route('employees.import.logs', ['search' => 'Searchable']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('employees/import-logs')
            ->has('batches', 1)
            ->where('batches.0.batch_id', $batchA));

    $this->actingAs($hr)
        ->get(route('employees.import.logs', ['search' => "LOG-B-{$suffix}"]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('batches', 1)
            ->where('batches.0.batch_id', $batchB));

    $this->actingAs($hr)
        ->get(route('employees.import.logs.download', ['batch' => $batchA]))
        ->assertDownload('employee-import-'.$batchA.'.json');

    $this->actingAs(createHrmsLoginUser('finance'))
        ->get(route('employees.import.logs.download', ['batch' => $batchA]))
        ->assertForbidden();
});
