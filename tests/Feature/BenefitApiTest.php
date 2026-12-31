<?php

use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\EmployeeProfile;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');

    $this->organisation = Organisation::query()->create([
        'org_name' => 'Benefits Test Organisation',
        'short_name' => 'BEN-'.Str::upper(Str::random(5)),
        'status' => 1,
    ]);

    $this->user = SalesCrmUser::factory()->create();
    $this->employee = Employee::query()->create([
        'user_id' => $this->user->id,
        'organisation_id' => $this->organisation->id,
        'emp_num' => 'BEN-'.Str::upper(Str::random(6)),
        'designation' => 'Employee',
        'division' => 'Operations',
        'joining_date' => today()->subYears(5)->toDateString(),
        'status' => 1,
    ]);
    EmployeeProfile::query()->create([
        'employee_id' => $this->employee->id,
        'marital_status' => 'single',
    ]);
    $this->token = $this->user->createToken('benefit-api-test')->plainTextToken;

    $this->benefitType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'applies_to' => 'dependent',
        'claim_count' => 2,
        'minimum_service_year' => 1,
        'marital_status' => 'unmarried',
        'allowed_relationships' => ['wife'],
        'allowed_documents' => ['approved claim form', 'passport'],
    ]);
});

test('authenticated users can list benefit request statuses with total counts', function () {
    $this->getJson('/api/v1/benefits/statuses')->assertUnauthorized();

    BenefitRequest::factory()->count(2)->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'submitted',
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'paid',
    ]);

    $otherUser = SalesCrmUser::factory()->create();
    $otherEmployee = Employee::query()->create([
        'user_id' => $otherUser->id,
        'organisation_id' => $this->organisation->id,
        'emp_num' => 'BEN-'.Str::upper(Str::random(6)),
        'designation' => 'Employee',
        'division' => 'Operations',
        'joining_date' => today()->subYears(3)->toDateString(),
        'status' => 1,
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $otherEmployee->id,
        'status' => 'approved',
    ]);

    $this->withToken($this->token)->getJson('/api/v1/benefits/statuses')
        ->assertOk()
        ->assertJsonPath('data.statuses.0', ['value' => 'draft', 'label' => 'Draft', 'total_count' => 0])
        ->assertJsonPath('data.statuses.1', ['value' => 'submitted', 'label' => 'Submitted', 'total_count' => 2])
        ->assertJsonPath('data.statuses.2', ['value' => 'approved', 'label' => 'Approved', 'total_count' => 0])
        ->assertJsonPath('data.statuses.3', ['value' => 'rejected', 'label' => 'Rejected', 'total_count' => 0])
        ->assertJsonPath('data.statuses.4', ['value' => 'paid', 'label' => 'Paid', 'total_count' => 1])
        ->assertJsonPath('data.statuses.5', ['value' => 'cancelled', 'label' => 'Cancelled', 'total_count' => 0])
        ->assertJsonCount(6, 'data.statuses');
});

test('employee can list eligible benefits and submit a request with all required documents', function () {
    $eligible = $this->withToken($this->token)->getJson('/api/v1/benefits');

    $eligible->assertOk()
        ->assertJsonPath('data.0.id', $this->benefitType->id)
        ->assertJsonPath('data.0.allowed_relationships.0', 'wife');

    $response = $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', [
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Annual dependent benefit claim.',
            'relationship' => 'wife',
            'documents' => [
                [
                    'name' => 'approved claim form',
                    'file' => UploadedFile::fake()->createWithContent('claim-form.pdf', '%PDF-1.4 claim form'),
                ],
                [
                    'name' => 'passport',
                    'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
                ],
            ],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.request.status', 'submitted')
        ->assertJsonPath('data.request.amount', null)
        ->assertJsonPath('data.request.currency', null)
        ->assertJsonMissingPath('data.request.documents.0.document_file');

    $benefitRequest = BenefitRequest::query()->with('documents')->firstOrFail();

    expect($benefitRequest->employee_id)->toBe($this->employee->id)
        ->and($benefitRequest->request_date->toDateString())->toBe(today()->toDateString())
        ->and($benefitRequest->approvalStatuses()->firstOrFail()->status)->toBe('submitted');

    $claimForm = $benefitRequest->documents->firstWhere('document_name', 'approved claim form');
    $passport = $benefitRequest->documents->firstWhere('document_name', 'passport');

    expect($claimForm->expiry_date->toDateString())->toBe(today()->endOfYear()->toDateString())
        ->and($passport->expiry_date)->toBeNull();

    Storage::disk('local')->assertExists($claimForm->document_file);
    Storage::disk('local')->assertExists($passport->document_file);

    $this->getJson('/api/v1/benefits/requests')
        ->assertOk()
        ->assertJsonStructure(['data' => ['requests' => [['approved_at', 'paid_at']]]])
        ->assertJsonPath('data.requests.0.approved_at', null)
        ->assertJsonPath('data.requests.0.paid_at', null);
});

test('documents without names are matched in order to the required documents', function () {
    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', [
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Annual dependent benefit claim.',
            'relationship' => 'wife',
            'documents' => [
                ['file' => UploadedFile::fake()->createWithContent('claim-form.pdf', '%PDF-1.4 claim form')],
                ['file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport')],
            ],
        ])
        ->assertCreated();

    $documents = BenefitRequest::query()->firstOrFail()->documents;

    expect($documents->pluck('document_name')->all())->toBe(['approved claim form', 'passport'])
        ->and($documents->firstWhere('document_name', 'approved claim form')->expiry_date)->not->toBeNull();
});

test('unnamed documents beyond the required documents are rejected', function () {
    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', [
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Annual dependent benefit claim.',
            'relationship' => 'wife',
            'documents' => [
                ['file' => UploadedFile::fake()->createWithContent('claim-form.pdf', '%PDF-1.4 claim form')],
                ['file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport')],
                ['file' => UploadedFile::fake()->createWithContent('extra.pdf', '%PDF-1.4 extra')],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('documents.2.name');
});

test('employee cannot submit a duplicate benefit request on the same day', function () {
    $payload = fn (): array => [
        'benefit_type_id' => $this->benefitType->id,
        'description' => 'Annual dependent benefit claim.',
        'relationship' => 'wife',
        'documents' => [
            [
                'name' => 'approved claim form',
                'file' => UploadedFile::fake()->createWithContent('claim-form.pdf', '%PDF-1.4 claim form'),
            ],
            [
                'name' => 'passport',
                'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
            ],
        ],
    ];

    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', $payload())
        ->assertCreated();

    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', $payload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('benefit_type_id');

    expect(BenefitRequest::query()->count())->toBe(1);
});

test('deleted benefit requests are hidden from employees and do not block another claim', function () {
    $this->benefitType->update(['claim_count' => 1]);
    $deletedRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->toDateString(),
        'relationship' => 'wife',
        'status' => 'submitted',
    ]);
    $document = BenefitDocument::factory()->create([
        'benefit_request_id' => $deletedRequest->id,
        'document_file' => 'benefits/requests/deleted-passport.pdf',
    ]);
    Storage::disk('local')->put($document->document_file, 'passport');
    $deletedRequest->delete();

    $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests')
        ->assertOk()
        ->assertJsonCount(0, 'data.requests');
    $this->getJson("/api/v1/benefits/requests/{$deletedRequest->id}")->assertNotFound();
    $this->getJson("/api/v1/benefits/requests/{$deletedRequest->id}/documents/{$document->id}")->assertNotFound();
    $this->getJson('/api/v1/benefits')->assertJsonPath('data.0.id', $this->benefitType->id);

    $this->post('/api/v1/benefits/requests', [
        'benefit_type_id' => $this->benefitType->id,
        'description' => 'Replacement claim.',
        'relationship' => 'wife',
        'documents' => [
            [
                'name' => 'approved claim form',
                'file' => UploadedFile::fake()->createWithContent('claim-form.pdf', '%PDF-1.4 claim form'),
            ],
            [
                'name' => 'passport',
                'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
            ],
        ],
    ], ['Accept' => 'application/json'])->assertCreated();
});

test('employee must satisfy previous claim document requirements before submitting again', function () {
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->subDay()->toDateString(),
        'status' => 'paid',
    ]);

    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', [
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Annual dependent benefit claim.',
            'relationship' => 'wife',
            'documents' => [
                [
                    'name' => 'approved claim form',
                    'file' => UploadedFile::fake()->createWithContent('claim-form.pdf', '%PDF-1.4 claim form'),
                ],
                [
                    'name' => 'passport',
                    'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('benefit_type_id');
});

test('an expired previous claim form does not block a new claim when other documents are approved', function () {
    $previousRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->subDay()->toDateString(),
        'status' => 'paid',
    ]);

    BenefitDocument::factory()->create([
        'benefit_request_id' => $previousRequest->id,
        'document_name' => 'approved claim form',
        'document_file' => 'benefits/requests/'.$previousRequest->id.'/claim-form.pdf',
        'status' => 'expired',
        'expiry_date' => today()->subDay()->toDateString(),
    ]);
    BenefitDocument::factory()->create([
        'benefit_request_id' => $previousRequest->id,
        'document_name' => 'passport',
        'document_file' => 'benefits/requests/'.$previousRequest->id.'/passport.pdf',
        'status' => 'approved',
    ]);

    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', [
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Annual dependent benefit claim.',
            'relationship' => 'wife',
            'documents' => [
                [
                    'name' => 'approved claim form',
                    'file' => UploadedFile::fake()->createWithContent('claim-form.pdf', '%PDF-1.4 claim form'),
                ],
                [
                    'name' => 'passport',
                    'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
                ],
            ],
        ])
        ->assertCreated();
});

test('paid imported claims without attachments satisfy previous document requirements', function () {
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'request_date' => today()->subDay()->toDateString(),
        'status' => 'paid',
        'is_imported' => true,
    ]);

    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', [
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Annual dependent benefit claim.',
            'relationship' => 'wife',
            'documents' => [
                [
                    'name' => 'approved claim form',
                    'file' => UploadedFile::fake()->createWithContent('claim-form.pdf', '%PDF-1.4 claim form'),
                ],
                [
                    'name' => 'passport',
                    'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
                ],
            ],
        ])
        ->assertCreated();
});

test('employee cannot submit an unallowed relationship or omit a required document', function () {
    $payload = [
        'benefit_type_id' => $this->benefitType->id,
        'description' => 'Annual dependent benefit claim.',
        'relationship' => 'father',
        'documents' => [
            [
                'name' => 'approved claim form',
                'file' => UploadedFile::fake()->createWithContent('claim-form.pdf', '%PDF-1.4 claim form'),
            ],
            [
                'name' => 'passport',
                'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
            ],
        ],
    ];

    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('relationship');

    unset($payload['documents'][1]);

    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('documents');
});

test('approved claim form must be uploaded as a PDF', function () {
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/rXcAAAAASUVORK5CYII=',
        true,
    );
    if ($png === false) {
        throw new RuntimeException('The test PNG fixture could not be decoded.');
    }

    $this->withToken($this->token)
        ->post('/api/v1/benefits/requests', [
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Annual dependent benefit claim.',
            'relationship' => 'wife',
            'documents' => [
                [
                    'name' => 'approved claim form',
                    'file' => UploadedFile::fake()->createWithContent('claim-form.png', $png),
                ],
                [
                    'name' => 'passport',
                    'file' => UploadedFile::fake()->createWithContent('passport.pdf', '%PDF-1.4 passport'),
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('documents');
});

test('employee cannot read another employees benefit request', function () {
    $otherRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id + 1,
    ]);

    $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests/'.$otherRequest->id)
        ->assertNotFound();
});

test('employee benefit request status history exposes status dates as date', function () {
    $benefitRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'paid',
    ]);
    $benefitRequest->approvalStatuses()->createMany([
        [
            'done_by' => $this->user->id,
            'done_on' => '2026-06-03 09:00:00',
            'status' => 'approved',
            'currency' => $benefitRequest->currency ?: 'AED',
        ],
        [
            'done_by' => $this->user->id,
            'done_on' => '2026-06-08 09:00:00',
            'status' => 'paid',
            'currency' => $benefitRequest->currency ?: 'AED',
        ],
    ]);

    $listResponse = $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests')
        ->assertOk()
        ->assertJsonPath('data.requests.0.approved_at', Date::parse('2026-06-03 09:00:00')->toISOString())
        ->assertJsonPath('data.requests.0.paid_at', Date::parse('2026-06-08 09:00:00')->toISOString());

    $detailResponse = $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests/'.$benefitRequest->id)
        ->assertOk();

    foreach ([
        $listResponse->json('data.requests.0.approval_statuses'),
        $detailResponse->json('data.request.approval_statuses'),
    ] as $statuses) {
        expect($statuses)->toHaveCount(2);
        foreach ($statuses as $status) {
            expect($status)->toHaveKey('date')
                ->and($status)->not->toHaveKey('done_on');
        }
    }
});

test('employee benefit request list includes per-status amount and count totals', function () {
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'submitted',
        'amount' => 100,
        'currency' => 'AED',
        'request_date' => '2026-07-12',
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'paid',
        'amount' => 40,
        'net_amount' => 40,
        'currency' => 'AED',
        'request_date' => '2026-08-12',
    ]);

    $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests?per_page=1')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 2)
        ->assertJsonPath('data.total_amount_claim', 140)
        ->assertJsonPath('data.total_count_claim', 2)
        ->assertJsonPath('data.total_amount_approved', 40)
        ->assertJsonPath('data.total_count_approved', 1)
        ->assertJsonPath('data.total_amount_submitted', 100)
        ->assertJsonPath('data.total_count_submitted', 1)
        ->assertJsonPath('data.total_amount_paid', 40)
        ->assertJsonPath('data.total_count_paid', 1)
        ->assertJsonPath('data.currency_paid', 'AED')
        ->assertJsonPath('data.total_amount_otp', 0)
        ->assertJsonPath('data.total_count_otp', 0)
        ->assertJsonPath('data.total_amount_deductions', 0)
        ->assertJsonPath('data.total_count_deductions', 0)
        ->assertJsonMissingPath('data.total_count_completed')
        ->assertJsonPath('data.total_count_rejected', 0)
        ->assertJsonPath('data.currency_rejected', null);

    $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests?status=paid')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.requests.0.status', 'paid')
        ->assertJsonPath('data.total_count_submitted', 1)
        ->assertJsonPath('data.total_amount_submitted', 100)
        ->assertJsonPath('data.currency_submitted', 'AED');

    $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests?status=paid&month=7&year=2026')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 0)
        ->assertJsonPath('data.total_count_submitted', 1)
        ->assertJsonPath('data.total_count_paid', 0)
        ->assertJsonPath('data.currency_paid', null);

    $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests?month=7&year=2025')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 0)
        ->assertJsonPath('data.total_count_submitted', 0);
});

test('employee benefit request totals do not label mixed currencies as one currency', function () {
    foreach (['AED', 'USD', null] as $currency) {
        BenefitRequest::factory()->create([
            'benefit_type_id' => $this->benefitType->id,
            'employee_id' => $this->employee->id,
            'status' => 'paid',
            'amount' => 40,
            'currency' => $currency,
        ]);
    }

    $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests')
        ->assertOk()
        ->assertJsonPath('data.total_count_paid', 3)
        ->assertJsonPath('data.currency_paid', null);
});

test('employee benefit request list can filter by day month and year', function () {
    foreach (['2026-11-05', '2026-11-06', '2025-11-05'] as $requestDate) {
        BenefitRequest::factory()->create([
            'benefit_type_id' => $this->benefitType->id,
            'employee_id' => $this->employee->id,
            'request_date' => $requestDate,
        ]);
    }

    $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests?day=5&month=11&year=2026')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.requests.0.request_date', '2026-11-05');

    $this->withToken($this->token)
        ->getJson('/api/v1/benefits/requests?day=32')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('day');
});
test('benefits that fail marital status or annual claim count are not listed', function () {
    $marriedOnlyBenefit = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'code' => 'BEN-MARRIED',
        'marital_status' => 'married',
    ]);

    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'paid',
        'request_date' => today()->toDateString(),
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->employee->id,
        'status' => 'submitted',
        'request_date' => today()->toDateString(),
    ]);

    $response = $this->withToken($this->token)->getJson('/api/v1/benefits');

    $response->assertOk()
        ->assertJsonMissing(['id' => $this->benefitType->id])
        ->assertJsonMissing(['id' => $marriedOnlyBenefit->id]);
});
