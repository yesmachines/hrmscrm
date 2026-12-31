<?php

use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\EmployeeProfile;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\BenefitRequestImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');

    $this->organisation = Organisation::query()->create([
        'org_name' => 'HR Benefit API Organisation',
        'short_name' => 'HB-'.Str::upper(Str::random(5)),
        'status' => 1,
    ]);

    $this->hr = createHrmsLoginUser('hr');
    $this->hrToken = $this->hr->createToken('hr-benefit-api-test')->plainTextToken;

    $employeeUser = SalesCrmUser::factory()->create();
    $this->employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'organisation_id' => $this->organisation->id,
        'emp_num' => 'HB-'.Str::upper(Str::random(6)),
        'employee_code' => 'EMP-'.Str::upper(Str::random(6)),
        'designation' => 'Employee',
        'division' => 'Operations',
        'joining_date' => today()->subYears(5)->toDateString(),
        'status' => 1,
    ]);
    EmployeeProfile::query()->create([
        'employee_id' => $this->employee->id,
        'marital_status' => 'single',
    ]);

    $this->benefitType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'allowed_documents' => ['approved claim form', 'passport'],
    ]);

    $this->pdfContent = function (): string {
        $pdf = new FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Text(10, 20, 'Employee claim form');

        return $pdf->Output('S');
    };
});

test('only HR and admin users can use the HR benefit APIs', function () {
    $this->getJson('/api/v1/hr/benefits/types')->assertUnauthorized();

    foreach (['finance', 'employee'] as $role) {
        $token = createHrmsLoginUser($role)->createToken('other-role')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/hr/benefits/types')
            ->assertForbidden();

        app('auth')->forgetGuards();
    }

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/types')
        ->assertOk();
});

test('HR can create, update, search and toggle benefit types with a claim form', function () {
    $payload = [
        'organisation_id' => $this->organisation->id,
        'name' => 'Education Allowance',
        'code' => 'edu-allowance',
        'applies_to' => 'dependent',
        'claim_count' => 2,
        'minimum_service_year' => 1,
        'marital_status' => 'married',
        'allowed_relationships' => ['Child', 'wife'],
        'allowed_documents' => ['approved claim form', 'school invoice'],
        'status' => 1,
    ];

    $created = $this->withToken($this->hrToken)
        ->post('/api/v1/hr/benefits/types', [
            ...$payload,
            'claim_form' => UploadedFile::fake()->createWithContent('claim.pdf', ($this->pdfContent)()),
        ], ['Accept' => 'application/json']);

    $created->assertCreated()
        ->assertJsonPath('data.type.code', 'EDU-ALLOWANCE')
        ->assertJsonPath('data.type.allowed_relationships', ['child', 'wife'])
        ->assertJsonPath('data.type.allowed_documents', ['approved claim form', 'school invoice']);

    $typeId = $created->json('data.type.id');
    $benefitType = BenefitType::query()->findOrFail($typeId);

    Storage::disk('local')->assertExists($benefitType->claim_form_file);

    $this->withToken($this->hrToken)
        ->get("/api/v1/hr/benefits/types/{$typeId}/claim-form")
        ->assertOk()
        ->assertDownload();

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/types?search=education&status=1')
        ->assertOk()
        ->assertJsonCount(1, 'data.types')
        ->assertJsonPath('data.types.0.id', $typeId)
        ->assertJsonPath('data.pagination.total', 1);

    $this->withToken($this->hrToken)
        ->putJson("/api/v1/hr/benefits/types/{$typeId}", [
            ...$payload,
            'name' => 'Education Support',
            'claim_count' => 3,
        ])
        ->assertOk()
        ->assertJsonPath('data.type.name', 'Education Support')
        ->assertJsonPath('data.type.claim_count', 3);

    $this->withToken($this->hrToken)
        ->postJson("/api/v1/hr/benefits/types/{$typeId}/status", ['status' => 0])
        ->assertOk()
        ->assertJsonPath('data.type.status', 0);

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/types?status=1&search=education')
        ->assertOk()
        ->assertJsonCount(0, 'data.types');
});

test('benefit type validation matches the web rules', function () {
    $this->withToken($this->hrToken)
        ->postJson('/api/v1/hr/benefits/types', [
            'organisation_id' => $this->organisation->id,
            'name' => 'Dependent Benefit',
            'code' => 'DEP-BEN',
            'applies_to' => 'dependent',
            'claim_count' => 1,
            'minimum_service_year' => 0,
            'marital_status' => 'any',
            'allowed_relationships' => ['cousin'],
            'allowed_documents' => ['passport'],
            'status' => 1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('allowed_relationships');

    $this->withToken($this->hrToken)
        ->postJson('/api/v1/hr/benefits/types', [
            'organisation_id' => $this->organisation->id,
            'name' => 'Employee Benefit',
            'code' => 'EMP-BEN',
            'applies_to' => 'employee',
            'claim_count' => 1,
            'minimum_service_year' => 0,
            'marital_status' => 'any',
            'allowed_documents' => ['passport', 'Passport'],
            'status' => 1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('allowed_documents');

    $this->withToken($this->hrToken)
        ->postJson('/api/v1/hr/benefits/types', [
            'organisation_id' => $this->organisation->id,
            'name' => 'Duplicate',
            'code' => $this->benefitType->code,
            'applies_to' => 'employee',
            'claim_count' => 1,
            'minimum_service_year' => 0,
            'marital_status' => 'any',
            'allowed_documents' => 'passport',
            'status' => 1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

test('HR can list organisations and the benefits an employee is eligible for', function () {
    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/organisations')
        ->assertOk()
        ->assertJsonFragment(['id' => $this->organisation->id, 'name' => 'HR Benefit API Organisation']);

    $this->withToken($this->hrToken)
        ->getJson("/api/v1/hr/benefits/employees/{$this->employee->id}/eligible-types")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->benefitType->id);

    $this->employee->update(['status' => 0]);

    $this->withToken($this->hrToken)
        ->getJson("/api/v1/hr/benefits/employees/{$this->employee->id}/eligible-types")
        ->assertNotFound();
});

test('HR can submit a request on behalf of an employee and view it with its documents', function () {
    $response = $this->withToken($this->hrToken)
        ->post('/api/v1/hr/benefits/requests', [
            'employee_id' => $this->employee->id,
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Submitted by HR.',
            'documents' => [
                [
                    'name' => 'approved claim form',
                    'file' => UploadedFile::fake()->createWithContent('claim-form.pdf', ($this->pdfContent)()),
                ],
                [
                    'name' => 'passport',
                    'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
                ],
            ],
        ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.request.status', 'submitted')
        ->assertJsonPath('data.request.employee.id', $this->employee->id)
        ->assertJsonPath('data.request.documents.0.name', 'approved claim form')
        ->assertJsonPath('data.request.history.0.status', 'submitted');

    $requestId = $response->json('data.request.id');
    $documentId = $response->json('data.request.documents.0.id');

    expect(BenefitRequest::query()->findOrFail($requestId)->approvalStatuses()->firstOrFail()->done_by)
        ->toBe($this->hr->id);

    $this->withToken($this->hrToken)
        ->getJson("/api/v1/hr/benefits/requests/{$requestId}")
        ->assertOk()
        ->assertJsonPath('data.request.description', 'Submitted by HR.');

    $this->withToken($this->hrToken)
        ->get("/api/v1/hr/benefits/requests/{$requestId}/documents/{$documentId}")
        ->assertOk()
        ->assertDownload();

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests?status=submitted&search='.$this->benefitType->code)
        ->assertOk()
        ->assertJsonCount(1, 'data.requests')
        ->assertJsonPath('data.requests.0.id', $requestId);

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests?status=rejected')
        ->assertOk()
        ->assertJsonCount(0, 'data.requests');
});

test('the HR API excludes deleted benefit requests and their documents', function () {
    $deletedRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
    ]);
    $document = BenefitDocument::factory()->create([
        'benefit_request_id' => $deletedRequest->id,
        'document_file' => 'benefits/requests/deleted-claim.pdf',
    ]);
    Storage::disk('local')->put($document->document_file, ($this->pdfContent)());
    $deletedRequest->delete();

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests')
        ->assertOk()
        ->assertJsonCount(0, 'data.requests');
    $this->getJson("/api/v1/hr/benefits/requests/{$deletedRequest->id}")->assertNotFound();
    $this->getJson("/api/v1/hr/benefits/requests/{$deletedRequest->id}/documents/{$document->id}")->assertNotFound();
});

test('HR can filter benefit requests by employee, year, month, status, date and benefit', function () {
    $otherEmployeeUser = SalesCrmUser::factory()->create();
    $otherEmployee = Employee::query()->create([
        'user_id' => $otherEmployeeUser->id,
        'organisation_id' => $this->organisation->id,
        'emp_num' => 'HB-'.Str::upper(Str::random(6)),
        'employee_code' => 'EMP-'.Str::upper(Str::random(6)),
        'designation' => 'Employee',
        'division' => 'Operations',
        'joining_date' => today()->subYears(5)->toDateString(),
        'status' => 1,
    ]);

    $otherBenefitType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
    ]);

    $todayRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->toDateString(),
        'status' => 'submitted',
    ]);
    $lastMonthRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->subMonthNoOverflow()->toDateString(),
        'status' => 'approved',
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $otherEmployee->id,
        'request_date' => today()->toDateString(),
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $otherBenefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->toDateString(),
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->subYear()->toDateString(),
    ]);

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests?'.http_build_query([
            'employeeId' => $this->employee->id,
            'year' => today()->year,
            'month' => today()->month,
            'status' => 'submitted',
            'dateFilter' => 'this_month',
            'benefitId' => $this->benefitType->id,
        ]))
        ->assertOk()
        ->assertJsonCount(1, 'data.requests')
        ->assertJsonPath('data.requests.0.id', $todayRequest->id);

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests?dateFilter=last_month')
        ->assertOk()
        ->assertJsonCount(1, 'data.requests')
        ->assertJsonPath('data.requests.0.id', $lastMonthRequest->id);

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests?month=13')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('month');

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests?dateFilter=not-a-date')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('dateFilter');
});

test('HR benefit request list includes per-status amount and count totals', function () {
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'submitted',
        'amount' => 125,
        'currency' => 'AED',
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'paid',
        'amount' => 25,
        'net_amount' => 25,
        'currency' => 'AED',
    ]);

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests?per_page=1')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 2)
        ->assertJsonPath('data.total_amount_claim', 150)
        ->assertJsonPath('data.total_count_claim', 2)
        ->assertJsonPath('data.total_amount_approved', 25)
        ->assertJsonPath('data.total_count_approved', 1)
        ->assertJsonPath('data.total_amount_submitted', 125)
        ->assertJsonPath('data.total_count_submitted', 1)
        ->assertJsonPath('data.total_amount_paid', 25)
        ->assertJsonPath('data.total_count_paid', 1)
        ->assertJsonPath('data.total_amount_otp', 0)
        ->assertJsonPath('data.total_count_otp', 0)
        ->assertJsonPath('data.total_amount_deductions', 0)
        ->assertJsonPath('data.total_count_deductions', 0)
        ->assertJsonPath('data.total_count_rejected', 0)
        ->assertJsonMissingPath('data.total_count_completed');
});

test('HR benefit request list can filter by day month and year', function () {
    foreach (['2026-11-05', '2026-11-06', '2025-11-05'] as $requestDate) {
        BenefitRequest::factory()->create([
            'benefit_type_id' => $this->benefitType->id,
            'employee_id' => $this->employee->id,
            'request_date' => $requestDate,
        ]);
    }

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests?day=5&month=11&year=2026')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.requests.0.request_date', '2026-11-05');

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests?day=32')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('day');
});

test('HR cannot submit on behalf of an inactive employee', function () {
    $this->employee->update(['status' => 0]);

    $this->withToken($this->hrToken)
        ->post('/api/v1/hr/benefits/requests', [
            'employee_id' => $this->employee->id,
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Submitted by HR.',
            'documents' => [
                [
                    'name' => 'approved claim form',
                    'file' => UploadedFile::fake()->createWithContent('claim-form.pdf', ($this->pdfContent)()),
                ],
                [
                    'name' => 'passport',
                    'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
                ],
            ],
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('employee_id');

    expect(BenefitRequest::query()->count())->toBe(0);
});

test('HR can approve a request with an amount, then mark it paid', function () {
    $approvedAt = now()->startOfSecond();
    $this->travelTo($approvedAt);

    $benefitRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'submitted',
    ]);
    $claimFormPath = 'benefits/requests/'.$benefitRequest->id.'/claim-form.pdf';
    Storage::disk('local')->put($claimFormPath, ($this->pdfContent)());
    BenefitDocument::factory()->create([
        'benefit_request_id' => $benefitRequest->id,
        'document_name' => 'approved claim form',
        'document_file' => $claimFormPath,
        'status' => 'submitted',
    ]);
    BenefitDocument::factory()->create([
        'benefit_request_id' => $benefitRequest->id,
        'document_name' => 'passport',
        'document_file' => 'benefits/requests/'.$benefitRequest->id.'/passport.pdf',
        'status' => 'submitted',
    ]);

    $this->withToken($this->hrToken)
        ->postJson("/api/v1/hr/benefits/requests/{$benefitRequest->id}/approve", [
            'amount' => 0,
            'currency' => 'AED',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    $this->withToken($this->hrToken)
        ->postJson("/api/v1/hr/benefits/requests/{$benefitRequest->id}/complete")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->withToken($this->hrToken)
        ->postJson("/api/v1/hr/benefits/requests/{$benefitRequest->id}/approve", [
            'amount' => '125.50',
            'currency' => 'aed',
            'comments' => 'Approved by HR.',
        ])
        ->assertOk()
        ->assertJsonPath('data.request.status', 'approved')
        ->assertJsonPath('data.request.approved_at', $approvedAt->toISOString())
        ->assertJsonPath('data.request.paid_at', null)
        ->assertJsonPath('data.request.amount', '125.50')
        ->assertJsonPath('data.request.currency', 'AED')
        ->assertJsonPath('data.request.history.0.status', 'approved')
        ->assertJsonStructure(['data' => ['request' => ['history' => [['date']]]]])
        ->assertJsonMissingPath('data.request.history.0.done_on')
        ->assertJsonPath('data.request.history.0.comments', 'Approved by HR.');

    $watermarked = $benefitRequest->documents()->where('document_name', 'approved claim form')->firstOrFail();

    expect($watermarked->document_file)->not->toBe($claimFormPath);
    Storage::disk('local')->assertMissing($claimFormPath);

    $this->withToken($this->hrToken)
        ->postJson("/api/v1/hr/benefits/requests/{$benefitRequest->id}/reject", ['comments' => 'Too late.'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $paidAt = $approvedAt->copy()->addHour();
    $this->travelTo($paidAt);

    $this->withToken($this->hrToken)
        ->postJson("/api/v1/hr/benefits/requests/{$benefitRequest->id}/complete")
        ->assertOk()
        ->assertJsonPath('data.request.status', 'paid');

    $this->getJson('/api/v1/hr/benefits/requests?status=paid')
        ->assertOk()
        ->assertJsonCount(1, 'data.requests')
        ->assertJsonPath('data.requests.0.status', 'paid')
        ->assertJsonPath('data.requests.0.approved_at', $approvedAt->toISOString())
        ->assertJsonPath('data.requests.0.paid_at', $paidAt->toISOString());

    $payment = $benefitRequest->approvalStatuses()->where('status', 'paid')->sole();
    expect($payment->done_by)->toBe($this->hr->id)
        ->and($payment->done_on->toISOString())->toBe($paidAt->toISOString());
});

test('HR can reject a submitted request with a reason', function () {
    $benefitRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'submitted',
    ]);

    $this->withToken($this->hrToken)
        ->postJson("/api/v1/hr/benefits/requests/{$benefitRequest->id}/reject", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('comments');

    $this->withToken($this->hrToken)
        ->postJson("/api/v1/hr/benefits/requests/{$benefitRequest->id}/reject", [
            'comments' => 'The submitted documents are incomplete.',
        ])
        ->assertOk()
        ->assertJsonPath('data.request.status', 'rejected')
        ->assertJsonPath('data.request.history.0.comments', 'The submitted documents are incomplete.')
        ->assertJsonPath('data.request.history.0.done_by', $this->hr->name);
});

test('HR can download import templates and import current-year history all or nothing', function () {
    $this->withToken($this->hrToken)
        ->get('/api/v1/hr/benefits/requests/import/template?format=csv')
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="benefit_requests_import_template.csv"');

    $this->withToken($this->hrToken)
        ->get('/api/v1/hr/benefits/requests/import/template')
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="benefit_requests_import_template.xlsx"');

    $this->withToken($this->hrToken)
        ->getJson('/api/v1/hr/benefits/requests/import/template?format=pdf')
        ->assertNotFound();

    $header = implode(',', BenefitRequestImportService::HEADERS);
    $validRow = "{$this->employee->employee_code},{$this->benefitType->code},".today()->toDateString().',,Imported claim,completed,125.50,AED,LEGACY-HR-1';
    $invalidRow = "{$this->employee->employee_code},UNKNOWN-CODE,".today()->toDateString().',,Bad row,completed,10.00,AED,LEGACY-HR-2';

    $this->withToken($this->hrToken)
        ->post('/api/v1/hr/benefits/requests/import', [
            'file' => UploadedFile::fake()->createWithContent('benefits.csv', "{$header}\n{$validRow}\n{$invalidRow}\n"),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable();

    expect(BenefitRequest::query()->count())->toBe(0);

    $this->withToken($this->hrToken)
        ->post('/api/v1/hr/benefits/requests/import', [
            'file' => UploadedFile::fake()->createWithContent('benefits.csv', "{$header}\n{$validRow}\n"),
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.imported_count', 1);

    $imported = BenefitRequest::query()->firstOrFail();

    expect($imported->request_no)->toBe('LEGACY-HR-1')
        ->and($imported->is_imported)->toBeTrue()
        ->and($imported->imported_by)->toBe($this->hr->id);
});
