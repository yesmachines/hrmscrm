<?php

use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\EmployeeProfile;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Support\Xlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Storage::fake('local');

    $this->organisation = Organisation::query()->create([
        'org_name' => 'Benefit Review Organisation',
        'short_name' => 'BR-'.Str::upper(Str::random(5)),
        'status' => 1,
    ]);

    $this->hr = createHrmsLoginUser('hr');
    $this->benefitType = BenefitType::factory()->create([
        'organisation_id' => $this->organisation->id,
        'allowed_documents' => ['approved claim form'],
    ]);
    $this->benefitRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => 987654,
        'status' => 'submitted',
    ]);

    $pdf = new FPDF;
    $pdf->AddPage();
    $pdf->SetFont('Arial', '', 12);
    $pdf->Text(10, 20, 'Employee claim form');

    $this->claimFormPath = 'benefits/requests/'.$this->benefitRequest->id.'/claim-form.pdf';
    Storage::disk('local')->put($this->claimFormPath, $pdf->Output('S'));
    $this->claimForm = BenefitDocument::factory()->create([
        'benefit_request_id' => $this->benefitRequest->id,
        'document_name' => 'approved claim form',
        'document_file' => $this->claimFormPath,
        'status' => 'submitted',
    ]);
});

test('benefit types paginate at the selected size and keep their filters', function () {
    BenefitType::factory()->count(26)->create([
        'organisation_id' => $this->organisation->id,
        'name' => 'Pagination Benefit',
        'status' => 1,
    ]);

    $this->actingAs($this->hr)
        ->get(route('benefit-types.index', ['search' => 'Pagination', 'status' => 1, 'per_page' => 25]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('benefits/types/index')
            ->has('benefitTypes.data', 25)
            ->where('benefitTypes.per_page', 25)
            ->where('benefitTypes.total', 26)
            ->where('benefitTypes.next_page_url', route('benefit-types.index', [
                'search' => 'Pagination', 'status' => 1, 'per_page' => 25, 'page' => 2,
            ])));
});

test('benefit requests can be filtered by benefit type and an inclusive date range while paging', function () {
    BenefitRequest::factory()->count(25)->create([
        'benefit_type_id' => $this->benefitType->id,
        'request_date' => '2026-08-12',
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'request_date' => '2026-08-13',
    ]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'request_date' => '2026-08-14',
    ]);
    $differentType = BenefitType::factory()->create(['organisation_id' => $this->organisation->id]);
    BenefitRequest::factory()->create([
        'benefit_type_id' => $differentType->id,
        'request_date' => '2026-08-12',
    ]);

    $filters = [
        'benefit_type_id' => $this->benefitType->id,
        'date_from' => '2026-08-12',
        'date_to' => '2026-08-13',
        'per_page' => 25,
    ];

    $this->actingAs($this->hr)
        ->get(route('benefit-requests.index', $filters))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 25)
            ->where('requests.total', 26)
            ->where('requests.per_page', 25)
            ->where('requests.next_page_url', route('benefit-requests.index', [...$filters, 'page' => 2])));
});

test('benefit totals group the selected employee claims by status across all pages', function () {
    $selectedEmployee = $this->benefitRequest->employee_id;
    $this->benefitRequest->update(['request_date' => '2026-08-12']);
    $paid = [
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $selectedEmployee,
        'request_date' => '2026-08-12',
        'status' => 'paid',
        'amount' => 15,
        'net_amount' => 15,
        'currency' => 'AED',
    ];
    BenefitRequest::factory()->count(11)->create($paid);
    BenefitRequest::factory()->create(array_replace($paid, ['employee_id' => $selectedEmployee + 1]));
    BenefitRequest::factory()->create(array_replace($paid, ['request_date' => '2026-07-12']));

    $this->actingAs($this->hr)
        ->get(route('benefit-requests.index', [
            'employee_id' => $selectedEmployee,
            'date_from' => '2026-08-01',
            'status' => 'paid',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 10)
            ->where('requests.total', 11)
            ->where('statusTotals.0.status', 'Total Claims')
            ->where('statusTotals.0.count', 12)
            ->where('statusTotals.1.status', 'Total Approved')
            ->where('statusTotals.1.count', 11)
            ->where('statusTotals.1.amounts.0.currency', 'AED')
            ->where('statusTotals.1.amounts.0.amount', '165.00')
            ->where('statusTotals.2.status', 'Total Paid')
            ->where('statusTotals.2.count', 11)
            ->where('statusTotals.2.amounts.0.currency', 'AED')
            ->where('statusTotals.2.amounts.0.amount', '165.00'));
});

test('HR can export all matching benefit requests regardless of page size', function () {
    $attributes = [
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->benefitRequest->employee_id,
        'request_date' => '2026-08-12',
        'status' => 'paid',
        'amount' => 150,
        'currency' => 'AED',
    ];
    $matching = BenefitRequest::factory()->count(11)->create($attributes);
    BenefitRequest::factory()->create(array_replace($attributes, ['request_date' => '2026-08-13']));
    BenefitRequest::factory()->create(array_replace($attributes, ['status' => 'approved']));
    BenefitRequest::factory()->create(array_replace($attributes, ['employee_id' => $attributes['employee_id'] + 1]));

    $response = $this->actingAs($this->hr)
        ->get(route('benefit-requests.export', [
            'employee_id' => $attributes['employee_id'],
            'status' => 'paid',
            'date_to' => '2026-08-12',
            'per_page' => 10,
        ]))
        ->assertOk()
        ->assertHeader('Content-Type', Xlsx::MIME_TYPE);

    $rows = array_column(readXlsxContents($response->getContent()), 'cells');
    expect(array_column(array_slice($rows, 1), 0))->toBe($matching->reverse()->pluck('request_no')->all())
        ->and(array_slice($rows[1], 5))->toBe(['2026-08-12', 'paid', '150', 'AED']);
});

test('HR benefit type form receives organisation choices', function () {
    $this->actingAs($this->hr)
        ->get(route('benefit-types.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('benefits/types/create')
            ->has('organisations', 1)
            ->where('organisations.0.id', $this->organisation->id)
        );
});

test('HR can submit an eligible benefit request on behalf of an employee', function () {
    $employeeUser = SalesCrmUser::factory()->create();
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'organisation_id' => $this->organisation->id,
        'emp_num' => 'BEN-'.Str::upper(Str::random(6)),
        'designation' => 'Employee',
        'division' => 'Operations',
        'joining_date' => today()->subYears(5)->toDateString(),
        'status' => 1,
    ]);
    EmployeeProfile::query()->create([
        'employee_id' => $employee->id,
        'marital_status' => 'married',
    ]);

    $this->actingAs($this->hr)
        ->get(route('benefit-requests.create', ['employee_id' => $employee->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('benefits/requests/create')
            ->where('selectedEmployeeId', $employee->id)
            ->where('benefitTypes.0.id', $this->benefitType->id)
        );

    $response = $this->actingAs($this->hr)
        ->post(route('benefit-requests.store'), [
            'employee_id' => $employee->id,
            'benefit_type_id' => $this->benefitType->id,
            'description' => 'Submitting the claim for the employee.',
            'documents' => [
                [
                    'name' => 'approved claim form',
                    'file' => UploadedFile::fake()->createWithContent(
                        'claim-form.pdf',
                        '%PDF-1.4 employee claim form',
                    ),
                ],
            ],
        ]);

    $benefitRequest = BenefitRequest::query()
        ->where('employee_id', $employee->id)
        ->firstOrFail();

    $response->assertRedirect(route('benefit-requests.show', $benefitRequest));

    expect($benefitRequest->status)->toBe('submitted')
        ->and($benefitRequest->approvalStatuses()->firstOrFail()->done_by)->toBe($this->hr->id)
        ->and($benefitRequest->documents()->firstOrFail()->expiry_date->toDateString())
        ->toBe(today()->endOfYear()->toDateString());
});

test('HR cannot submit a benefit request for an employee outside the benefit organisation', function () {
    $employeeUser = SalesCrmUser::factory()->create();
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'organisation_id' => $this->organisation->id,
        'emp_num' => 'BEN-'.Str::upper(Str::random(6)),
        'designation' => 'Employee',
        'division' => 'Operations',
        'joining_date' => today()->subYears(5)->toDateString(),
        'status' => 1,
    ]);
    $otherOrganisation = Organisation::query()->create([
        'org_name' => 'Other Benefit Organisation',
        'short_name' => 'OTHER-'.Str::upper(Str::random(5)),
        'status' => 1,
    ]);
    $otherBenefitType = BenefitType::factory()->create([
        'organisation_id' => $otherOrganisation->id,
        'allowed_documents' => ['approved claim form'],
    ]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.create', ['employee_id' => $employee->id]))
        ->post(route('benefit-requests.store'), [
            'employee_id' => $employee->id,
            'benefit_type_id' => $otherBenefitType->id,
            'description' => 'This request must not be accepted.',
            'documents' => [
                [
                    'name' => 'approved claim form',
                    'file' => UploadedFile::fake()->createWithContent(
                        'claim-form.pdf',
                        '%PDF-1.4 employee claim form',
                    ),
                ],
            ],
        ])
        ->assertRedirect(route('benefit-requests.create', ['employee_id' => $employee->id]))
        ->assertSessionHasErrors('benefit_type_id');

    expect(BenefitRequest::query()->where('employee_id', $employee->id)->exists())->toBeFalse();
});

test('HR can reject a request and records the reason', function () {
    $this->actingAs($this->hr)
        ->post(route('benefit-requests.reject', $this->benefitRequest), [
            'comments' => 'The submitted documents are incomplete.',
        ])
        ->assertRedirect(route('benefit-requests.show', $this->benefitRequest));

    expect($this->benefitRequest->fresh()->status)->toBe('rejected');

    $this->assertDatabaseHas('benefit_approval_statuses', [
        'benefit_request_id' => $this->benefitRequest->id,
        'done_by' => $this->hr->id,
        'status' => 'rejected',
        'comments' => 'The submitted documents are incomplete.',
    ]);
});

test('HR can approve and complete a request with an approved claim watermark', function () {
    $this->actingAs($this->hr)
        ->post(route('benefit-requests.approve', $this->benefitRequest), [
            'amount' => '125.50',
            'currency' => 'aed',
            'comments' => 'Approved by HR.',
        ])
        ->assertRedirect(route('benefit-requests.show', $this->benefitRequest));

    $approvedRequest = BenefitRequest::query()->findOrFail($this->benefitRequest->id);
    $approvedDocument = BenefitDocument::query()
        ->where('benefit_request_id', $approvedRequest->id)
        ->firstOrFail();

    expect($approvedRequest->status)->toBe('approved')
        ->and($approvedRequest->amount)->toBe('125.50')
        ->and($approvedRequest->currency)->toBe('AED')
        ->and($approvedDocument->status)->toBe('approved')
        ->and($approvedDocument->document_file)->not->toBe($this->claimFormPath);

    Storage::disk('local')->assertMissing($this->claimFormPath);
    Storage::disk('local')->assertExists($approvedDocument->document_file);

    $this->assertDatabaseHas('benefit_approval_statuses', [
        'benefit_request_id' => $this->benefitRequest->id,
        'done_by' => $this->hr->id,
        'status' => 'approved',
        'comments' => 'Approved by HR.',
    ]);

    $historyCount = $approvedRequest->approvalStatuses()->count();

    $this->actingAs($this->hr)
        ->post(route('benefit-requests.complete', $approvedRequest))
        ->assertRedirect(route('benefit-requests.show', $approvedRequest));

    expect($approvedRequest->fresh()->status)->toBe('paid')
        ->and($approvedRequest->approvalStatuses()->count())->toBe($historyCount + 1);

    $payment = $approvedRequest->approvalStatuses()->where('status', 'paid')->sole();
    expect($payment->done_by)->toBe($this->hr->id)
        ->and($payment->done_on)->not->toBeNull();
});

test('HR cannot approve a request with a non-PDF claim form', function () {
    $invalidPath = 'benefits/requests/'.$this->benefitRequest->id.'/claim-form.png';
    Storage::disk('local')->put($invalidPath, 'not a PDF');
    $this->claimForm->update(['document_file' => $invalidPath]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.show', $this->benefitRequest))
        ->post(route('benefit-requests.approve', $this->benefitRequest), [
            'amount' => '125.50',
            'currency' => 'AED',
        ])
        ->assertRedirect(route('benefit-requests.show', $this->benefitRequest))
        ->assertSessionHasErrors('documents');

    expect($this->benefitRequest->fresh()->status)->toBe('submitted')
        ->and($this->claimForm->fresh()->status)->toBe('submitted');
});

test('finance users cannot access HR benefit administration', function () {
    $financeUser = createHrmsLoginUser('finance');

    $this->actingAs($financeUser)
        ->get(route('benefit-requests.index'))
        ->assertForbidden();
    $this->get(route('benefit-requests.export'))->assertForbidden();

    $this->delete(route('benefit-requests.destroy', $this->benefitRequest))
        ->assertForbidden();
    $this->assertModelExists($this->benefitRequest);
});

test('HR can permanently delete a benefit request and its attachments and approval history', function () {
    $activeRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $this->benefitType->id,
        'employee_id' => $this->benefitRequest->employee_id,
    ]);
    $approval = $this->benefitRequest->approvalStatuses()->create([
        'done_by' => $this->hr->id,
        'done_on' => now(),
        'status' => 'submitted',
        'currency' => $this->benefitRequest->currency ?: 'AED',
    ]);

    $this->actingAs($this->hr)
        ->post(route('benefit-requests.destroy', [
            'benefit_request' => $this->benefitRequest,
            '_method' => 'DELETE',
        ]))
        ->assertRedirect(route('benefit-requests.index'));

    $this->assertModelMissing($this->benefitRequest);
    $this->assertModelMissing($this->claimForm);
    $this->assertModelMissing($approval);
    Storage::disk('local')->assertMissing($this->claimFormPath);

    $this->get(route('benefit-requests.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('requests.total', 1)
            ->where('requests.data.0.id', $activeRequest->id));
    $this->get(route('benefit-requests.show', $this->benefitRequest))->assertNotFound();
    $this->get(route('benefit-requests.documents.download', [$this->benefitRequest, $this->claimForm]))
        ->assertNotFound();
    $this->post(route('benefit-requests.approve', $this->benefitRequest))->assertNotFound();

});

it('allows HR to edit a benefit request and logs amount changes to review history', function () {
    $employee = Employee::query()->create([
        'user_id' => $this->hr->id,
        'emp_num' => 'BEN-EDIT-'.uniqid(),
        'designation' => 'Engineer',
        'division' => 'Sales',
        'status' => 1,
    ]);

    $this->benefitRequest->update([
        'employee_id' => $employee->id,
        'status' => 'approved',
        'amount' => '1200.00',
        'currency' => 'AED',
        'remarks' => 'Original benefit note',
    ]);

    $this->actingAs($this->hr)
        ->from(route('benefit-requests.index'))
        ->patch(route('benefit-requests.update', $this->benefitRequest), [
            'benefit_type_id' => $this->benefitRequest->benefit_type_id,
            'employee_id' => $this->benefitRequest->employee_id,
            'request_date' => $this->benefitRequest->request_date->toDateString(),
            'amount' => '1500.00',
            'currency' => 'AED',
            'remarks' => 'Updated benefit note',
            'comments' => 'Previous amount: AED 1200.00 -> New amount: AED 1500.00',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('benefit-requests.index'));

    $this->benefitRequest->refresh();
    expect((float) $this->benefitRequest->amount)->toBe(1500.0)
        ->and($this->benefitRequest->remarks)->toBe('Updated benefit note')
        ->and($this->benefitRequest->status)->toBe('approved');

    $history = $this->benefitRequest->approvalStatuses()->latest('id')->first();
    expect($history)->not->toBeNull()
        ->and($history->done_by)->toBe($this->hr->id)
        ->and($history->status)->toBe('approved')
        ->and($history->comments)->toBe('Previous amount: AED 1200.00 -> New amount: AED 1500.00');
});
