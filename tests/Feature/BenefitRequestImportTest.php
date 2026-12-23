<?php

use App\Models\BenefitApprovalStatus;
use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\BenefitRequestImportService;
use App\Support\Xlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->organisation = Organisation::query()->create([
        'org_name' => 'Benefit Import Organisation',
        'short_name' => 'BI-'.Str::upper(Str::random(5)),
        'status' => 1,
    ]);

    $this->hr = createHrmsLoginUser('hr');
    $employeeUser = SalesCrmUser::factory()->create();
    $this->employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'organisation_id' => $this->organisation->id,
        'emp_num' => 'BI-'.Str::upper(Str::random(6)),
        'employee_code' => 'EMP-'.Str::upper(Str::random(6)),
        'designation' => 'Employee',
        'division' => 'Operations',
        'joining_date' => today()->subYears(2)->toDateString(),
        'status' => 1,
    ]);
    $this->benefitType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'code' => 'BEN-'.Str::upper(Str::random(6)),
        'applies_to' => 'employee',
        'allowed_relationships' => [],
    ]);

    $this->buildXls = function (array $rows): string {
        $headers = BenefitRequestImportService::EXCEL_HEADERS;
        $keys = array_map(
            fn (string $header): string => str_replace(' ', '_', strtolower($header)),
            $headers,
        );

        return Xlsx::write('Benefits', [
            $headers,
            ...array_map(
                fn (array $row): array => array_map(
                    fn (string $key): string => (string) ($row[$key] ?? ''),
                    $keys,
                ),
                $rows,
            ),
        ]);
    };

    $this->readXlsx = fn (string $contents): array => readXlsxContents($contents);
});

test('HR can download the Excel template and the old import page redirects to the list', function () {
    $this->actingAs($this->hr)
        ->get(route('benefit-requests.import'))
        ->assertRedirect(route('benefit-requests.index'));

    $response = $this->actingAs($this->hr)
        ->get(route('benefit-requests.import.template'));

    $response->assertOk()
        ->assertHeader(
            'Content-Disposition',
            'attachment; filename="benefit_requests_import_template.xlsx"',
        );

    $rows = ($this->readXlsx)($response->getContent());

    expect($response->headers->get('Content-Type'))->toBe(Xlsx::MIME_TYPE)
        ->and($rows[0]['cells'])->toBe(BenefitRequestImportService::EXCEL_HEADERS);
});

test('HR can upload the Excel template', function () {
    $rows = ($this->readXlsx)(app(BenefitRequestImportService::class)->generateTemplateExcel());
    $rows[1]['cells'][0] = $this->employee->employee_code;
    $rows[1]['cells'][4] = $this->benefitType->name;
    $xls = Xlsx::write('Benefits', [$rows[0]['cells'], $rows[1]['cells']]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->createWithContent('benefits.xlsx', $xls),
        ])
        ->assertRedirect(route('benefit-requests.index'));

    $importedRequest = BenefitRequest::query()->firstOrFail();

    expect($importedRequest->employee_id)->toBe($this->employee->id)
        ->and($importedRequest->benefit_type_id)->toBe($this->benefitType->id)
        ->and($importedRequest->status)->toBe('paid')
        ->and($importedRequest->is_imported)->toBeTrue();
});

test('HR can import birthday vouchers from card numbers and voucher dates', function (string $voucherAmount, ?string $amount, ?string $currency) {
    $this->benefitType->update(['name' => 'Birthday Voucher']);
    $voucherDate = today()->startOfYear();
    $workbook = Xlsx::write('Birthday Vouchers', [
        ["ID\nCARD NO", 'NAME', 'DOB', "MONTH BIRTHDAY\nVOUCHER RECEIVED", 'ORGINAL HIRE DATE', 'BIRTHDAY BENEFIT'],
        [$this->employee->emp_num, 'Ignored Name', 'Ignored DOB', $voucherDate->format('d-M'), 'Ignored Hire Date', $voucherAmount],
    ]);
    $payload = ['organisation_id' => $this->organisation->id, 'birthday_voucher' => '1'];

    $this->actingAs($this->hr)->from(route('benefit-requests.index'))
        ->post(route('benefit-requests.import.store'), [
            ...$payload,
            'file' => UploadedFile::fake()->createWithContent('birthday.xlsx', $workbook),
        ])->assertRedirect(route('benefit-requests.index'))->assertSessionHasNoErrors();

    $benefit = BenefitRequest::query()->sole();
    expect($benefit->employee_id)->toBe($this->employee->id)
        ->and($benefit->benefit_type_id)->toBe($this->benefitType->id)
        ->and($benefit->request_date->toDateString())->toBe($voucherDate->toDateString())
        ->and($benefit->paidAt()->toDateString())->toBe($voucherDate->toDateString())
        ->and($benefit->status)->toBe('paid')
        ->and($benefit->amount)->toBe($amount)
        ->and($benefit->currency)->toBe($currency);

    $this->post(route('benefit-requests.import.store'), [
        ...$payload,
        'file' => UploadedFile::fake()->createWithContent('birthday.xlsx', $workbook),
    ])->assertSessionHasErrors('file');

    expect(BenefitRequest::query()->count())->toBe(1);
})->with([
    'amount and currency' => ['200 AED', '200.00', 'AED'],
    'unknown amount' => ['NA', null, null],
]);

test('HR can import paid SELF workbooks with paid dates, blank currency and no relationship header', function () {
    $this->benefitType->update(['name' => 'Self Airticket Allowance']);
    $paidOn = today();
    $headers = ['employee_code', 'employee Name', 'benefit_code', 'request_date', 'Category', 'description', 'status', 'amount', 'currency', 'request_no', 'paid on'];
    $row = [$this->employee->emp_num, '', '', 'NA', 'SELF', 'SELF AIRTICKET ALLOWANCE', 'PAID', '1500', '', '', $paidOn->format('d-m-Y')];

    $this->actingAs($this->hr)->from(route('benefit-requests.index'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'benefit_type_in_description' => '1',
            'file' => UploadedFile::fake()->createWithContent('self.xlsx', Xlsx::write('Benefits', [$headers, $row])),
        ])->assertRedirect(route('benefit-requests.index'))->assertSessionHasNoErrors();

    $benefit = BenefitRequest::query()->sole();
    expect($benefit->benefit_type_id)->toBe($this->benefitType->id)
        ->and($benefit->request_date->toDateString())->toBe($paidOn->toDateString())
        ->and($benefit->currency)->toBe('AED')
        ->and($benefit->relationship)->toBeNull()
        ->and($benefit->paidAt()->toDateString())->toBe($paidOn->toDateString());
});

test('Description mode still rejects unusable dates and missing dependent relationships', function (string $requestDate, ?string $paidOn, bool $isDependent, string $expectedError) {
    $this->benefitType->update([
        'name' => 'Legacy Allowance',
        'applies_to' => $isDependent ? 'dependent' : 'employee',
        'allowed_relationships' => $isDependent ? ['child'] : [],
    ]);
    $headers = ['employee_code', 'request_date', 'Category', 'description', 'status', 'amount', 'currency', 'paid on'];
    $row = [$this->employee->emp_num, $requestDate ?: today()->toDateString(), 'SELF', 'Legacy Allowance', 'PAID', '1500', 'AED', $paidOn ?? today()->toDateString()];

    $this->actingAs($this->hr)->from(route('benefit-requests.index'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'benefit_type_in_description' => '1',
            'file' => UploadedFile::fake()->createWithContent('invalid.xlsx', Xlsx::write('Benefits', [$headers, $row])),
        ])->assertSessionHasErrors('file');

    expect(session('errors')->first('file'))->toContain($expectedError)
        ->and(BenefitRequest::query()->count())->toBe(0);
})->with([
    'missing payment date' => ['NA', '', false, 'request_date is required'],
    'invalid explicit request date' => ['invalid', null, false, "request_date 'invalid' is invalid"],
    'dependent benefit' => ['', null, true, 'relationship is required for dependent benefits'],
]);

test('HR can match benefit types in Description without falling back to Category', function () {
    $descriptionType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'name' => 'Dependent Airticket Allowance 2026',
        'applies_to' => 'dependent',
        'allowed_relationships' => ['son'],
    ]);
    $otherOrganisation = Organisation::query()->create([
        'org_name' => 'Outside description import', 'short_name' => 'ODI', 'status' => 1,
    ]);
    $outsideType = BenefitType::factory()->create([
        'organisation_id' => $otherOrganisation->id,
        'name' => 'Dependent Insurance',
    ]);
    $row = [
        'employee_code' => $this->employee->employee_code,
        'request_date' => today()->toDateString(),
        'relationship' => 'SON',
        'category' => $this->benefitType->name,
        'description' => 'DEPENDENT AIRTICKET ALLOWANCE 2026',
        'status' => 'PAID',
        'amount' => '1500',
        'currency' => 'AED',
    ];
    $payload = ['organisation_id' => $this->organisation->id, 'benefit_type_in_description' => '1'];

    $this->actingAs($this->hr)->from(route('benefit-requests.index'))
        ->post(route('benefit-requests.import.store'), [
            ...$payload,
            'file' => UploadedFile::fake()->createWithContent('mixed.xlsx', ($this->buildXls)([
                $row,
                [...$row, 'description' => $outsideType->name],
            ])),
        ])->assertSessionHasErrors('file');

    expect(session('errors')->first('file'))->toContain("Row 3: Description '{$outsideType->name}' was not found")
        ->and(BenefitRequest::query()->count())->toBe(0);

    $this->post(route('benefit-requests.import.store'), [
        ...$payload,
        'file' => UploadedFile::fake()->createWithContent('benefits.xlsx', ($this->buildXls)([$row])),
    ])->assertRedirect(route('benefit-requests.index'));

    expect(BenefitRequest::query()->sole()->benefit_type_id)->toBe($descriptionType->id);
});

test('HR can import the sample layout with employee numbers and pending-dues adjustments', function () {
    $secondBenefitType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'name' => 'Second Imported Benefit',
        'code' => 'BEN-'.Str::upper(Str::random(6)),
        'applies_to' => 'employee',
        'allowed_relationships' => [],
    ]);
    $paidOn = today()->subDay();
    $xls = ($this->buildXls)([
        [
            'employee_code' => $this->employee->employee_code,
            'category' => strtoupper($this->benefitType->name),
            'request_date' => today()->format('d-m-Y'),
            'description' => 'Paid benefit.',
            'status' => 'PAID',
            'amount' => '1500',
            'currency' => 'AED',
            'paid_on' => $paidOn->format('d-m-Y'),
        ],
        [
            'employee_code' => $this->employee->emp_num,
            'category' => $secondBenefitType->name,
            'request_date' => today()->format('d-m-Y'),
            'description' => 'Adjusted benefit.',
            'status' => 'Adjusted Against Pending Dues',
            'amount' => '250.50',
            'currency' => 'AED',
        ],
    ]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->createWithContent('benefits.xlsx', $xls),
        ])
        ->assertRedirect(route('benefit-requests.index'));

    $paidRequest = BenefitRequest::query()->where('benefit_type_id', $this->benefitType->id)->firstOrFail();
    $adjustedRequest = BenefitRequest::query()->where('benefit_type_id', $secondBenefitType->id)->firstOrFail();
    $paidHistory = $paidRequest->approvalStatuses()->firstOrFail();
    $adjustedHistory = $adjustedRequest->approvalStatuses()->firstOrFail();

    expect($paidRequest->status)->toBe('paid')
        ->and($paidRequest->paidAt()?->toDateString())->toBe($paidOn->toDateString())
        ->and($paidRequest->approvedAt())->toBeNull()
        ->and($paidRequest->amount)->toBe('1500.00')
        ->and($paidRequest->request_date->toDateString())->toBe(today()->toDateString())
        ->and($paidHistory->status)->toBe('paid')
        ->and($paidHistory->comments)->toBe('Imported status: PAID.')
        ->and($paidHistory->done_by)->toBe($this->hr->id)
        ->and($paidHistory->done_on->toDateString())->toBe($paidOn->toDateString())
        ->and($adjustedRequest->status)->toBe('paid')
        ->and($adjustedRequest->paidAt())->toBeNull()
        ->and($adjustedHistory->comments)->toBe('Imported status: ADJUSTED AGAINST PENDING DUES.')
        ->and($adjustedHistory->done_on->toDateString())->toBe(today()->toDateString());
});

test('HR can import history while preserving supplied request numbers and generating blank ones', function (string $organisationCode) {
    $this->organisation->update(['short_name' => strtolower($organisationCode)]);
    $secondBenefitType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'code' => 'BEN-'.Str::upper(Str::random(6)),
        'applies_to' => 'employee',
        'allowed_relationships' => [],
    ]);

    $xls = ($this->buildXls)([
        [
            'employee_code' => $this->employee->employee_code,
            'benefit_code' => $this->benefitType->code,
            'request_date' => today()->toDateString(),
            'description' => 'Imported completed benefit.',
            'status' => 'completed',
            'amount' => '125.50',
            'currency' => 'aed',
            'request_no' => 'LEGACY-BEN-001',
        ],
        [
            'employee_code' => $this->employee->employee_code,
            'benefit_code' => $secondBenefitType->code,
            'request_date' => today()->toDateString(),
            'description' => 'Imported submitted benefit.',
            'status' => 'submitted',
        ],
    ]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->createWithContent('benefits.xlsx', $xls),
        ])
        ->assertRedirect(route('benefit-requests.index'));

    $requests = BenefitRequest::query()->orderBy('id')->get();

    expect($requests)->toHaveCount(2)
        ->and($requests[0]->request_no)->toBe('LEGACY-BEN-001')
        ->and($requests[0]->status)->toBe('paid')
        ->and($requests[0]->amount)->toBe('125.50')
        ->and($requests[0]->currency)->toBe('AED')
        ->and($requests[0]->is_imported)->toBeTrue()
        ->and($requests[0]->imported_by)->toBe($this->hr->id)
        ->and($requests[1]->request_no)->toMatch('/^'.$organisationCode.'-BEN-[A-Z0-9]{12}$/')
        ->and($requests[1]->status)->toBe('submitted')
        ->and($requests[1]->amount)->toBeNull()
        ->and($requests[1]->currency)->toBeNull()
        ->and(BenefitDocument::query()->count())->toBe(0)
        ->and(BenefitApprovalStatus::query()->count())->toBe(0);
})->with(['YM', 'YA']);

test('duplicate claims within a file reject the entire upload and identify their rows', function () {
    $row = [
        'employee_code' => $this->employee->employee_code,
        'benefit_code' => $this->benefitType->code,
        'request_date' => today()->toDateString(),
        'description' => 'Duplicate imported benefit.',
        'status' => 'paid',
        'amount' => '100.00',
        'currency' => 'AED',
    ];
    $xls = ($this->buildXls)([
        [...$row, 'request_no' => 'LEGACY-BEN-002'],
        [...$row, 'request_no' => 'LEGACY-BEN-003'],
    ]);

    $response = $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->createWithContent('benefits.xlsx', $xls),
        ]);

    $response->assertRedirect(route('benefit-requests.import'))
        ->assertSessionHasErrors('file');

    expect(session('errors')->first('file'))->toContain('Rows 2, 3')
        ->and(BenefitRequest::query()->count())->toBe(0);
});

test('a claim matching an existing request is rejected without creating other rows', function () {
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->toDateString(),
        'status' => 'cancelled',
    ]);

    $secondBenefitType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'code' => 'BEN-'.Str::upper(Str::random(6)),
        'applies_to' => 'employee',
        'allowed_relationships' => [],
    ]);
    $xls = ($this->buildXls)([
        [
            'employee_code' => $this->employee->employee_code,
            'benefit_code' => $secondBenefitType->code,
            'request_date' => today()->toDateString(),
            'description' => 'A valid row that must not be partially imported.',
            'status' => 'submitted',
        ],
        [
            'employee_code' => $this->employee->employee_code,
            'benefit_code' => $this->benefitType->code,
            'request_date' => today()->toDateString(),
            'description' => 'Duplicate existing benefit.',
            'status' => 'paid',
            'amount' => '100.00',
            'currency' => 'AED',
            'request_no' => 'LEGACY-BEN-004',
        ],
    ]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->createWithContent('benefits.xlsx', $xls),
        ])
        ->assertRedirect(route('benefit-requests.import'))
        ->assertSessionHasErrors('file');

    expect(BenefitRequest::query()->count())->toBe(1);
});

test('import can reuse the request number of a permanently deleted claim', function () {
    $deletedRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->toDateString(),
        'request_no' => 'LEGACY-DELETED-001',
    ]);
    $deletedRequest->delete();

    $xls = ($this->buildXls)([[
        'employee_code' => $this->employee->employee_code,
        'benefit_code' => $this->benefitType->code,
        'request_date' => today()->toDateString(),
        'description' => 'Replacement imported claim.',
        'status' => 'submitted',
        'request_no' => $deletedRequest->request_no,
    ]]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.index'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->createWithContent('benefits.xlsx', $xls),
        ])
        ->assertRedirect(route('benefit-requests.index'))
        ->assertSessionHasNoErrors();

    $this->assertModelMissing($deletedRequest);
    expect(BenefitRequest::query()->sole()->request_no)->toBe($deletedRequest->request_no);
});

test('invalid rows reject the entire upload without partially importing valid rows', function () {
    $xls = ($this->buildXls)([
        [
            'employee_code' => $this->employee->employee_code,
            'benefit_code' => $this->benefitType->code,
            'request_date' => today()->toDateString(),
            'description' => 'This row would otherwise be valid.',
            'status' => 'submitted',
        ],
        [
            'employee_code' => 'UNKNOWN-EMPLOYEE',
            'benefit_code' => $this->benefitType->code,
            'request_date' => today()->toDateString(),
            'description' => 'This row is invalid.',
            'status' => 'submitted',
        ],
    ]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->createWithContent('benefits.xlsx', $xls),
        ])
        ->assertRedirect(route('benefit-requests.import'))
        ->assertSessionHasErrors('file');

    expect(BenefitRequest::query()->count())->toBe(0);
});

test('import validates the current year, benefit organisation, and dependent relationship', function () {
    $otherOrganisation = Organisation::query()->create([
        'org_name' => 'Other Benefit Import Organisation',
        'short_name' => 'OBI-'.Str::upper(Str::random(5)),
        'status' => 1,
    ]);
    $dependentBenefit = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'code' => 'BEN-'.Str::upper(Str::random(6)),
        'applies_to' => 'dependent',
        'allowed_relationships' => ['child'],
    ]);
    $otherOrganisationBenefit = BenefitType::factory()->create([
        'organisation_id' => $otherOrganisation->id,
        'code' => 'BEN-'.Str::upper(Str::random(6)),
        'applies_to' => 'employee',
        'allowed_relationships' => [],
    ]);
    $xls = ($this->buildXls)([
        [
            'employee_code' => $this->employee->employee_code,
            'benefit_code' => $dependentBenefit->code,
            'request_date' => today()->toDateString(),
            'relationship' => 'wife',
            'description' => 'Invalid dependent relationship.',
            'status' => 'submitted',
        ],
        [
            'employee_code' => $this->employee->employee_code,
            'benefit_code' => $this->benefitType->code,
            'request_date' => today()->subYear()->toDateString(),
            'description' => 'Out-of-year benefit.',
            'status' => 'submitted',
        ],
        [
            'employee_code' => $this->employee->employee_code,
            'benefit_code' => $otherOrganisationBenefit->code,
            'request_date' => today()->toDateString(),
            'description' => 'Benefit from another organisation.',
            'status' => 'submitted',
        ],
    ]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->createWithContent('benefits.xlsx', $xls),
        ])
        ->assertRedirect(route('benefit-requests.import'))
        ->assertSessionHasErrors('file');

    $errorMessage = session('errors')->first('file');

    expect($errorMessage)
        ->toContain("relationship 'wife' is not allowed")
        ->toContain('current year')
        ->toContain("benefit_code '{$otherOrganisationBenefit->code}' was not found")
        ->and(BenefitRequest::query()->count())->toBe(0);
});

test('benefit import rejects an inactive organisation', function () {
    $this->organisation->update(['status' => 0]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.index'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->create('benefits.xlsx'),
        ])
        ->assertRedirect(route('benefit-requests.index'))
        ->assertSessionHasErrors('organisation_id');

    expect(BenefitRequest::query()->count())->toBe(0);
});

test('benefit import auto-detects each employee organisation and matches benefit type and prefix when organisation_id is omitted', function () {
    $otherOrganisation = Organisation::query()->create([
        'org_name' => 'Other Org', 'short_name' => 'OTH', 'status' => 1,
    ]);
    $otherEmployee = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create()->id,
        'organisation_id' => $otherOrganisation->id,
        'emp_num' => 'OTH-'.Str::upper(Str::random(6)),
        'employee_code' => 'OTH-'.Str::upper(Str::random(6)),
        'designation' => 'Engineer',
        'division' => 'Operations',
        'status' => 1,
    ]);
    $otherBenefitType = BenefitType::factory()->create([
        'organisation_id' => $otherOrganisation->id,
        'name' => $this->benefitType->name,
        'code' => 'OTH-MED-1',
    ]);

    $xlsx = Xlsx::write('Benefit_Import_Template', [
        ['employee_code', 'benefit_code', 'request_date', 'relationship', 'Category', 'description', 'status', 'amount', 'currency', 'request_no', 'paid on'],
        [$this->employee->emp_num, '', '2026-09-04', '', $this->benefitType->name, 'Medical Insurance', 'PAID', '1756', 'AED', '', '2026-09-04'],
        [$otherEmployee->emp_num, '', '2026-09-04', '', $otherBenefitType->name, 'Medical Insurance', 'PAID', '1756', 'AED', '', '2026-09-04'],
    ]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.index'))
        ->post(route('benefit-requests.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('mixed_benefits.xlsx', $xlsx),
        ])
        ->assertRedirect(route('benefit-requests.index'))
        ->assertSessionHasNoErrors();

    $req1 = BenefitRequest::query()->where('employee_id', $this->employee->id)->firstOrFail();
    $req2 = BenefitRequest::query()->where('employee_id', $otherEmployee->id)->firstOrFail();

    expect($req1->benefit_type_id)->toBe($this->benefitType->id)
        ->and($req2->benefit_type_id)->toBe($otherBenefitType->id)
        ->and($req1->request_no)->toStartWith($this->organisation->short_name.'-BEN-')
        ->and($req2->request_no)->toStartWith('OTH-BEN-');
});

test('benefit import scopes employee aliases and rejects the whole workbook for an out of scope row', function () {
    $otherOrganisation = Organisation::query()->create([
        'org_name' => 'Outside Benefits', 'short_name' => 'OBI', 'status' => 1,
    ]);
    $outsideEmployee = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create()->id,
        'organisation_id' => $otherOrganisation->id,
        'emp_num' => $this->employee->employee_code,
        'employee_code' => 'OUT-'.Str::upper(Str::random(8)),
        'designation' => 'Employee',
        'division' => 'Operations',
        'status' => 1,
    ]);
    $validRow = [
        'employee_code' => $this->employee->employee_code,
        'benefit_code' => $this->benefitType->code,
        'request_date' => today()->toDateString(),
        'description' => 'In-scope benefit.',
        'status' => 'submitted',
    ];
    $outsideRow = [...$validRow, 'employee_code' => $outsideEmployee->employee_code];

    $this->actingAs($this->hr)->from(route('benefit-requests.index'))
        ->post(route('benefit-requests.import.store'), [
            'organisation_id' => $this->organisation->id,
            'file' => UploadedFile::fake()->createWithContent('mixed.xlsx', ($this->buildXls)([$validRow, $outsideRow])),
        ])->assertSessionHasErrors('file');

    expect(session('errors')->first('file'))->toContain('Row 3:', $outsideEmployee->employee_code)
        ->and(BenefitRequest::query()->count())->toBe(0);

    $this->post(route('benefit-requests.import.store'), [
        'organisation_id' => $this->organisation->id,
        'file' => UploadedFile::fake()->createWithContent('scoped.xlsx', ($this->buildXls)([$validRow])),
    ])->assertRedirect(route('benefit-requests.index'));

    expect(BenefitRequest::query()->sole()->employee_id)->toBe($this->employee->id);
});
