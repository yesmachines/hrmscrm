<?php

use App\Models\BenefitApprovalStatus;
use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\BenefitRequestImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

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

    $this->buildCsv = function (array $rows): string {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('Failed to create a test CSV stream.');
        }

        fputcsv($handle, BenefitRequestImportService::HEADERS, ',', '"', '');

        foreach ($rows as $row) {
            fputcsv(
                $handle,
                array_map(
                    fn (string $header): string => (string) ($row[$header] ?? ''),
                    BenefitRequestImportService::HEADERS,
                ),
                ',',
                '"',
                '',
            );
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        if ($csv === false) {
            throw new RuntimeException('Failed to read the test CSV stream.');
        }

        return $csv;
    };
});

test('HR can open the import page and download XLS and CSV templates', function () {
    $this->actingAs($this->hr)
        ->get(route('benefit-requests.import'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('benefits/requests/import')
        );

    $response = $this->actingAs($this->hr)
        ->get(route('benefit-requests.import.template'));

    $response->assertOk()
        ->assertHeader(
            'Content-Disposition',
            'attachment; filename="benefit_requests_import_template.xls"',
        );

    $this->assertStringContainsString('<Workbook', $response->getContent());
    $this->assertStringContainsString('employee_code', $response->getContent());

    $csvResponse = $this->actingAs($this->hr)
        ->get(route('benefit-requests.import.template', ['format' => 'csv']));

    $csvResponse->assertOk()
        ->assertHeader(
            'Content-Disposition',
            'attachment; filename="benefit_requests_import_template.csv"',
        );

    $this->assertStringContainsString(
        implode(',', BenefitRequestImportService::HEADERS),
        $csvResponse->getContent(),
    );
});

test('HR can upload the Excel-compatible XLS template', function () {
    $xls = app(BenefitRequestImportService::class)->generateTemplateExcel();
    $xls = str_replace(
        ['EMP001', 'BEN001'],
        [$this->employee->employee_code, $this->benefitType->code],
        $xls,
    );

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('benefits.xls', $xls),
        ])
        ->assertRedirect(route('benefit-requests.index'));

    $importedRequest = BenefitRequest::query()->firstOrFail();

    expect($importedRequest->employee_id)->toBe($this->employee->id)
        ->and($importedRequest->benefit_type_id)->toBe($this->benefitType->id)
        ->and($importedRequest->status)->toBe('completed')
        ->and($importedRequest->is_imported)->toBeTrue();
});

test('HR can import history while preserving supplied request numbers and generating blank ones', function () {
    $secondBenefitType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'code' => 'BEN-'.Str::upper(Str::random(6)),
        'applies_to' => 'employee',
        'allowed_relationships' => [],
    ]);

    $csv = ($this->buildCsv)([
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
            'file' => UploadedFile::fake()->createWithContent('benefits.csv', $csv),
        ])
        ->assertRedirect(route('benefit-requests.index'));

    $requests = BenefitRequest::query()->orderBy('id')->get();

    expect($requests)->toHaveCount(2)
        ->and($requests[0]->request_no)->toBe('LEGACY-BEN-001')
        ->and($requests[0]->status)->toBe('completed')
        ->and($requests[0]->amount)->toBe('125.50')
        ->and($requests[0]->currency)->toBe('AED')
        ->and($requests[0]->is_imported)->toBeTrue()
        ->and($requests[0]->imported_by)->toBe($this->hr->id)
        ->and($requests[1]->request_no)->toStartWith('BEN-'.today()->format('Y').'-')
        ->and($requests[1]->status)->toBe('submitted')
        ->and($requests[1]->amount)->toBeNull()
        ->and($requests[1]->currency)->toBeNull()
        ->and(BenefitDocument::query()->count())->toBe(0)
        ->and(BenefitApprovalStatus::query()->count())->toBe(0);
});

test('duplicate claims within a file reject the entire upload and identify their rows', function () {
    $row = [
        'employee_code' => $this->employee->employee_code,
        'benefit_code' => $this->benefitType->code,
        'request_date' => today()->toDateString(),
        'description' => 'Duplicate imported benefit.',
        'status' => 'completed',
        'amount' => '100.00',
        'currency' => 'AED',
    ];
    $csv = ($this->buildCsv)([
        [...$row, 'request_no' => 'LEGACY-BEN-002'],
        [...$row, 'request_no' => 'LEGACY-BEN-003'],
    ]);

    $response = $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('benefits.csv', $csv),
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
    $csv = ($this->buildCsv)([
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
            'status' => 'completed',
            'amount' => '100.00',
            'currency' => 'AED',
            'request_no' => 'LEGACY-BEN-004',
        ],
    ]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.import'))
        ->post(route('benefit-requests.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('benefits.csv', $csv),
        ])
        ->assertRedirect(route('benefit-requests.import'))
        ->assertSessionHasErrors('file');

    expect(BenefitRequest::query()->count())->toBe(1);
});

test('invalid rows reject the entire upload without partially importing valid rows', function () {
    $csv = ($this->buildCsv)([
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
            'file' => UploadedFile::fake()->createWithContent('benefits.csv', $csv),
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
    $csv = ($this->buildCsv)([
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
            'file' => UploadedFile::fake()->createWithContent('benefits.csv', $csv),
        ])
        ->assertRedirect(route('benefit-requests.import'))
        ->assertSessionHasErrors('file');

    $errorMessage = session('errors')->first('file');

    expect($errorMessage)
        ->toContain("relationship 'wife' is not allowed")
        ->toContain('current year')
        ->toContain("does not belong to the employee's organisation")
        ->and(BenefitRequest::query()->count())->toBe(0);
});
