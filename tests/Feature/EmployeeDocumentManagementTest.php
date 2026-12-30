<?php

use App\Models\DocumentType;
use App\Models\EmployeeDocument;
use App\Models\EmployeeDocumentFile;
use App\Models\HrmsNotification;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Support\NotificationType;
use Database\Seeders\DocumentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    DB::connection('salescrm')->table('personal_access_tokens')->delete();
    DB::connection('salescrm')->table('employee_managers')->delete();
    DB::connection('salescrm')->table('employees')->delete();
    DB::connection('salescrm')->table('users')->delete();
    Storage::fake('s3');
    $this->seed(DocumentSeeder::class);
});

test('admin can view employee documents in crm and approve submissions', function () {
    $admin = createHrmsLoginUser('admin');

    $salesUser = SalesCrmUser::query()->create([
        'name' => 'CRM Employee',
        'email' => 'crm.emp@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $salesUser->id,
        'emp_num' => 'EMP-CRM-001',
        'designation' => 'Analyst',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    $passportType = DocumentType::query()->where('document_code', 'passport')->first();

    $doc = EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $passportType->id,
        'document_title' => 'Passport',
        'document_number' => 'N98765432',
        'status' => 'submitted',
    ]);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.index'))
        ->assertOk();

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.show', $doc))
        ->assertOk();

    $this->actingAs($admin)
        ->post(route('employee-documents.approve', $doc), [
            'remarks' => 'Passport verified against physical original copy.',
        ])
        ->assertRedirect();

    expect($doc->fresh()->status)->toBe('approved')
        ->and($doc->fresh()->remarks)->toBe('Passport verified against physical original copy.')
        ->and($doc->histories()->where('action_type', 'approved')->latest('id')->value('remarks'))
        ->toBe('Passport verified against physical original copy.');
});

test('all documents excludes HR and letter request categories and direct upload hides them', function () {
    $admin = createHrmsLoginUser('admin');

    $hrDocumentType = DocumentType::query()->where('document_code', 'hr_policy')->firstOrFail();
    $letterRequestType = DocumentType::query()->where('document_code', 'noc')->firstOrFail();
    $personalDocumentType = DocumentType::query()->where('document_code', 'passport')->firstOrFail();

    $hrDocument = EmployeeDocument::query()->create([
        'employee_id' => 1001,
        'document_type_id' => $hrDocumentType->id,
        'document_title' => 'HR Policy Document',
        'status' => 'approved',
    ]);
    $letterRequest = EmployeeDocument::query()->create([
        'employee_id' => 1001,
        'document_type_id' => $letterRequestType->id,
        'document_title' => 'NOC Letter Request',
        'status' => 'submitted',
    ]);
    $personalDocument = EmployeeDocument::query()->create([
        'employee_id' => 1001,
        'document_type_id' => $personalDocumentType->id,
        'document_title' => 'Passport Document',
        'status' => 'approved',
    ]);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.index'))
        ->assertInertia(fn ($page) => $page
            ->component('employee-documents/index')
            ->where('documents.data', fn ($documents) => collect($documents)->pluck('id')->all() === [$personalDocument->id])
            ->where('categories', fn ($categories) => collect($categories)->every(
                fn ($category) => ! in_array($category['short_code'], ['hr_docs', 'letter_requests'], true),
            )));

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.create'))
        ->assertInertia(fn ($page) => $page
            ->component('employee-documents/create')
            ->where('categories', fn ($categories) => collect($categories)->every(
                fn ($category) => ! in_array($category['short_code'], ['hr_docs', 'letter_requests'], true),
            )));

    expect($hrDocument->exists)->toBeTrue()
        ->and($letterRequest->exists)->toBeTrue();
});

test('admin document listing paginates documents and preserves search filters across pages', function () {
    $admin = createHrmsLoginUser('admin');
    $passportType = DocumentType::query()->where('document_code', 'passport')->firstOrFail();

    foreach (range(1, 16) as $number) {
        EmployeeDocument::query()->create([
            'employee_id' => 1001,
            'document_type_id' => $passportType->id,
            'document_title' => "Passport {$number}",
            'status' => 'approved',
        ]);
    }

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.index', ['search' => 'Passport']))
        ->assertInertia(fn ($page) => $page
            ->component('employee-documents/index')
            ->where('documents.total', 16)
            ->where('documents.per_page', 15)
            ->where('documents.current_page', 1)
            ->where('documents.data', fn ($documents) => count($documents) === 15)
            ->where('documents.links', fn ($links) => collect($links)
                ->filter(fn ($link) => $link['url'] !== null)
                ->every(fn ($link) => str_contains($link['url'], 'search=Passport'))));

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.index', ['search' => 'Passport', 'page' => 2]))
        ->assertInertia(fn ($page) => $page
            ->where('documents.current_page', 2)
            ->where('documents.data', fn ($documents) => count($documents) === 1)
            ->where('documents.data.0.document_title', 'Passport 1'));
});

test('admin document listing combines employee search with category and status filters', function () {
    $admin = createHrmsLoginUser('admin');
    $salesUser = SalesCrmUser::query()->create([
        'name' => 'Combined Filter Employee',
        'email' => 'combined.filter@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    $employee = Employee::query()->create([
        'user_id' => $salesUser->id,
        'emp_num' => 'EMP-FILTER-001',
        'designation' => 'Analyst',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    $passportType = DocumentType::query()->where('document_code', 'passport')->firstOrFail();
    $otherDocumentType = DocumentType::query()
        ->where('category_id', '!=', $passportType->category_id)
        ->firstOrFail();
    $matchingDocument = EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $passportType->id,
        'document_title' => 'Approved Passport',
        'status' => 'approved',
    ]);
    EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $passportType->id,
        'document_title' => 'Submitted Passport',
        'status' => 'submitted',
    ]);
    EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $otherDocumentType->id,
        'document_title' => 'Approved Other Document',
        'status' => 'approved',
    ]);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.index', [
            'search' => 'Combined Filter Employee',
            'category_id' => $passportType->category_id,
            'status' => 'approved',
        ]))
        ->assertInertia(fn ($page) => $page
            ->component('employee-documents/index')
            ->where('documents.total', 1)
            ->where('documents.data.0.id', $matchingDocument->id)
            ->where('filters.search', 'Combined Filter Employee')
            ->where('filters.category_id', (string) $passportType->category_id)
            ->where('filters.status', 'approved'));
});

test('admin document edit page is available only to the matching creator role when enabled before approval', function () {
    $admin = createHrmsLoginUser('admin');
    $hr = createHrmsLoginUser('hr');

    $salesUser = SalesCrmUser::query()->create([
        'name' => 'Editable CRM Employee',
        'email' => 'editable.crm.employee@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    $employee = Employee::query()->create([
        'user_id' => $salesUser->id,
        'emp_num' => 'EMP-EDIT-001',
        'designation' => 'Analyst',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    $documentType = DocumentType::query()->where('document_code', 'passport')->firstOrFail();
    $documentType->update([
        'editable_before_approval' => true,
        'field_requires' => [],
    ]);
    $adminCreatedDocument = EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $documentType->id,
        'document_title' => 'Admin Created Passport',
        'created_by' => $admin->id,
        'status' => 'submitted',
    ]);
    $hrCreatedDocument = EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $documentType->id,
        'document_title' => 'HR Created Passport',
        'created_by' => $hr->id,
        'status' => 'submitted',
    ]);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.edit', $adminCreatedDocument))
        ->assertOk();

    $this->actingAs($admin)
        ->put(route('employee-documents.update', $adminCreatedDocument), [
            'employee_id' => $employee->id,
            'category_id' => $documentType->category_id,
            'document_type_id' => $documentType->id,
            'document_title' => 'Updated Admin Passport',
            'document_number' => 'EDIT-123',
            'remarks' => 'Checked by the document creator role.',
        ])
        ->assertRedirect(route('employee-documents.show', $adminCreatedDocument));

    expect($adminCreatedDocument->fresh()->document_title)->toBe('Updated Admin Passport')
        ->and($adminCreatedDocument->histories()->latest('id')->value('remarks'))
        ->toBe('Document details updated by Admin');

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.edit', $hrCreatedDocument))
        ->assertForbidden();

    $documentType->update(['editable_before_approval' => false]);
    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('employee-documents.edit', $adminCreatedDocument))
        ->assertForbidden();
});

test('admin can directly upload document for an employee', function () {
    $admin = createHrmsLoginUser('admin');

    $salesUser = SalesCrmUser::query()->create([
        'name' => 'Direct Upload Emp',
        'email' => 'direct.upload@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $salesUser->id,
        'emp_num' => 'EMP-CRM-002',
        'designation' => 'Manager',
        'division' => 'HR',
        'status' => 1,
        'has_report' => false,
    ]);

    $offerType = DocumentType::query()->where('document_code', 'offer_letter')->first();
    $file = UploadedFile::fake()->create('offer_letter.pdf', 300, 'application/pdf');

    $this->actingAs($admin)
        ->post(route('employee-documents.store'), [
            'employee_id' => $employee->id,
            'category_id' => $offerType->category_id,
            'document_type_id' => $offerType->id,
            'document_title' => 'Official Offer Letter 2026',
            'file' => $file,
        ])
        ->assertRedirect(route('employee-documents.index'));

    $createdDoc = EmployeeDocument::query()->where('employee_id', $employee->id)->first();
    expect($createdDoc)->not->toBeNull()
        ->and($createdDoc->status)->toBe('approved');

    $offerNotification = HrmsNotification::query()
        ->where('notifiable_id', $salesUser->id)
        ->where('entity_id', $createdDoc->id)
        ->sole();
    expect($offerNotification->type)->toBe(NotificationType::DocumentUploaded->value)
        ->and($offerNotification->body)->toBe('HR has uploaded "Official Offer Letter 2026".');

    $this->actingAs($admin)
        ->get(route('employee-documents.file', $createdDoc))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('employee-documents.download', $createdDoc))
        ->assertOk()
        ->assertDownload();
});

test('admin, hr, and finance web uploads approve documents requiring hr approval immediately and notify the employee', function () {
    $passportType = DocumentType::query()->where('document_code', 'passport')->firstOrFail();
    expect($passportType->requires_hr_approval)->toBeTrue();

    $targetUser = SalesCrmUser::query()->create([
        'name' => 'Web Auto Approve Employee',
        'email' => 'web.auto.approve@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $targetUser->id,
        'emp_num' => 'EMP-WEB-AUTO-001',
        'designation' => 'Analyst',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    foreach (['admin', 'hr', 'finance'] as $role) {
        $uploader = createHrmsLoginUser($role, [
            'email' => "{$role}.web.uploader@example.com",
        ]);
        $title = strtoupper($role).' Uploaded Passport';

        $this->actingAs($uploader)
            ->post(route('employee-documents.store'), [
                'employee_id' => $employee->id,
                'category_id' => $passportType->category_id,
                'document_type_id' => $passportType->id,
                'document_title' => $title,
                'document_number' => strtoupper($role).'-PASS-100',
                'expiry_date' => now()->addYear()->toDateString(),
                'file' => UploadedFile::fake()->create("{$role}_passport.pdf", 300, 'application/pdf'),
            ])
            ->assertRedirect(route('employee-documents.index'))
            ->assertSessionHas('toast.message', 'Document uploaded and approved successfully.');

        $document = EmployeeDocument::query()
            ->where('employee_id', $employee->id)
            ->where('document_title', $title)
            ->firstOrFail();

        expect($document->status)->toBe('approved')
            ->and(HrmsNotification::query()
                ->where('entity_id', $document->id)
                ->where('type', NotificationType::DocumentSubmitted->value)
                ->exists())->toBeFalse();

        $notification = HrmsNotification::query()
            ->where('notifiable_id', $targetUser->id)
            ->where('entity_id', $document->id)
            ->sole();

        expect($notification->type)->toBe(NotificationType::DocumentApproved->value)
            ->and($notification->body)->toBe("HR uploaded and approved \"{$title}\".");
    }
});

test('admin visa upload validates and saves uid based on field_requires', function () {
    $admin = createHrmsLoginUser('admin');

    $salesUser = SalesCrmUser::query()->create([
        'name' => 'Visa Upload Employee',
        'email' => 'visa.upload@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $salesUser->id,
        'emp_num' => 'EMP-CRM-VISA',
        'designation' => 'Specialist',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    $visaType = DocumentType::query()->where('document_code', 'visa')->firstOrFail();
    $visaType->update([
        'field_requires' => [
            'ref_number' => true,
            'issue_date' => true,
            'expiry_date' => true,
            'attachments' => true,
            'uid' => true,
            'total_experience' => true,
        ],
    ]);

    $this->actingAs($admin)
        ->from(route('employee-documents.create'))
        ->post(route('employee-documents.store'), [
            'category_id' => $visaType->category_id,
            'document_type_id' => $visaType->id,
            'document_title' => 'Employee Visa',
        ])
        ->assertRedirect(route('employee-documents.create'))
        ->assertSessionHasErrors([
            'employee_id',
            'document_number',
            'issue_date',
            'expiry_date',
            'file',
            'uid',
            'total_experience',
        ]);

    $this->actingAs($admin)
        ->from(route('employee-documents.create'))
        ->post(route('employee-documents.store'), [
            'employee_id' => $employee->id,
            'document_type_id' => $visaType->id,
        ])
        ->assertRedirect(route('employee-documents.create'))
        ->assertSessionHasErrors([
            'category_id',
            'document_title',
            'document_number',
            'issue_date',
            'expiry_date',
            'file',
            'uid',
            'total_experience',
        ]);

    $this->actingAs($admin)
        ->from(route('employee-documents.create'))
        ->post(route('employee-documents.store'), [
            'employee_id' => $employee->id,
            'category_id' => $visaType->category_id,
            'document_type_id' => $visaType->id,
            'document_title' => 'Employee Visa',
        ])
        ->assertRedirect(route('employee-documents.create'))
        ->assertSessionHasErrors([
            'document_number',
            'issue_date',
            'expiry_date',
            'file',
            'uid',
            'total_experience',
        ]);

    $this->actingAs($admin)
        ->from(route('employee-documents.create'))
        ->post(route('employee-documents.store'), [
            'employee_id' => $employee->id,
            'category_id' => $visaType->category_id,
            'document_type_id' => $visaType->id,
            'document_title' => 'Employee Visa',
            'document_number' => 'VISA-REF-100',
            'issue_date' => now()->addDay()->toDateString(),
            'expiry_date' => now()->toDateString(),
            'uid' => '123456789',
            'total_experience' => '4.5',
            'file' => UploadedFile::fake()->create('visa.pdf', 300, 'application/pdf'),
        ])
        ->assertRedirect(route('employee-documents.create'))
        ->assertSessionHasErrors(['issue_date', 'expiry_date']);

    $this->actingAs($admin)
        ->from(route('employee-documents.create'))
        ->post(route('employee-documents.store'), [
            'employee_id' => $employee->id,
            'category_id' => $visaType->category_id,
            'document_type_id' => $visaType->id,
            'document_title' => 'Employee Visa',
            'document_number' => 'VISA&REF-100',
            'issue_date' => now()->subDay()->toDateString(),
            'expiry_date' => now()->addDay()->toDateString(),
            'uid' => 'VISA-UID-12345',
            'total_experience' => '4.5',
            'file' => UploadedFile::fake()->create('visa.pdf', 300, 'application/pdf'),
        ])
        ->assertRedirect(route('employee-documents.create'))
        ->assertSessionHasErrors(['document_number', 'uid']);

    $this->actingAs($admin)
        ->post(route('employee-documents.store'), [
            'employee_id' => $employee->id,
            'category_id' => $visaType->category_id,
            'document_type_id' => $visaType->id,
            'document_title' => 'Employee Visa',
            'document_number' => 'VISA-REF-100',
            'issue_date' => now()->subDay()->toDateString(),
            'expiry_date' => now()->addDay()->toDateString(),
            'uid' => '123456789012345',
            'total_experience' => '4.5',
            'file' => UploadedFile::fake()->create('visa.pdf', 300, 'application/pdf'),
        ])
        ->assertRedirect(route('employee-documents.index'));

    $document = EmployeeDocument::query()
        ->where('employee_id', $employee->id)
        ->where('document_type_id', $visaType->id)
        ->firstOrFail();

    $this->assertDatabaseHas('employee_request_details', [
        'employee_document_id' => $document->id,
        'field_key' => 'uid',
        'field_value' => '123456789012345',
    ]);
    $this->assertDatabaseHas('employee_request_details', [
        'employee_document_id' => $document->id,
        'field_key' => 'total_experience',
        'field_value' => '4.5',
    ]);
});

test('user can download blank form pdf for education allowance claim, nominee declaration, and air ticket claim', function () {
    $admin = createHrmsLoginUser('admin');

    $codes = ['education_allowance_claim', 'nomination_form', 'air_ticket_claim'];

    foreach ($codes as $code) {
        $type = DocumentType::query()->where('document_code', $code)->firstOrFail();

        $response = $this->actingAs($admin)
            ->get(route('document-types.blank-form', ['document_type' => $type->id, 'download' => 1]));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
});

test('employee can download blank form via api, upload completed form, and hr can approve it', function () {
    $salesUser = SalesCrmUser::query()->create([
        'name' => 'Fahad Employee',
        'email' => 'fahad@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);

    $employee = Employee::query()->create([
        'user_id' => $salesUser->id,
        'emp_num' => 'EMP-DOCS-099',
        'designation' => 'Sales Engineer',
        'division' => 'Machinery',
        'status' => 1,
        'has_report' => false,
    ]);

    $token = $salesUser->createToken('test')->plainTextToken;

    // 1. Download/view blank form via API
    $eduType = DocumentType::query()->where('document_code', 'education_allowance_claim')->firstOrFail();

    $apiFormResponse = $this->withToken($token)->getJson("/api/v1/documents/types/{$eduType->id}/blank-form");
    $apiFormResponse->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.document_code', 'education_allowance_claim');

    // 2. Employee uploads filled & signed PDF
    $filledPdf = UploadedFile::fake()->create('filled_education_claim.pdf', 800, 'application/pdf');

    $uploadResponse = $this->withToken($token)->postJson('/api/v1/documents', [
        'document_type_id' => $eduType->id,
        'document_title' => 'Education Allowance Claim 2026',
        'document_number' => 'EDU-CLM-001',
        'remarks' => 'Completed form with school fee receipt attached.',
        'file' => $filledPdf,
    ]);

    $uploadResponse->assertStatus(201);

    $submittedDoc = EmployeeDocument::query()->where('employee_id', $employee->id)->where('document_type_id', $eduType->id)->first();
    expect($submittedDoc)->not->toBeNull()
        ->and($submittedDoc->status)->toBe('submitted');

    // 3. HR approves the document
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->post(route('employee-documents.approve', $submittedDoc), [
            'remarks' => 'School receipts verified, approved for AED 12,000.',
        ])
        ->assertRedirect();

    expect($submittedDoc->fresh()->status)->toBe('approved');
});

test('employee document reminders api lists only the authenticated employees expiring or expired documents with hr filters', function () {
    $today = now()->startOfDay();

    $user = SalesCrmUser::query()->create([
        'name' => 'Reminder Employee',
        'email' => 'reminder.emp@example.com',
        'password' => Hash::make('Password123!'),
    ]);
    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => 'EMP-REM-001',
        'designation' => 'Engineer',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    $otherUser = SalesCrmUser::query()->create([
        'name' => 'Other Reminder Employee',
        'email' => 'other.reminder@example.com',
        'password' => Hash::make('Password123!'),
    ]);
    $otherEmployee = Employee::query()->create([
        'user_id' => $otherUser->id,
        'emp_num' => 'EMP-REM-002',
        'designation' => 'Engineer',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    $passportType = DocumentType::query()->where('document_code', 'passport')->firstOrFail();
    $visaType = DocumentType::query()->where('document_code', 'visa')->firstOrFail();
    $emiratesIdType = DocumentType::query()->where('document_code', 'emirates_id')->firstOrFail();

    $expiredDoc = EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $passportType->id,
        'document_number' => 'PASS-EXPIRED',
        'expiry_date' => $today->copy()->subDays(5)->toDateString(),
        'status' => 'approved',
    ]);
    $criticalDoc = EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $visaType->id,
        'document_number' => 'VISA-CRIT',
        'expiry_date' => $today->copy()->addDays(15)->toDateString(),
        'status' => 'approved',
    ]);
    $warningDoc = EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $emiratesIdType->id,
        'document_number' => 'EID-WARN',
        'expiry_date' => $today->copy()->addDays(60)->toDateString(),
        'status' => 'approved',
    ]);
    // Should be excluded (> 90 days, null expiry, and belonging to another employee)
    EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $passportType->id,
        'document_number' => 'PASS-FAR',
        'expiry_date' => $today->copy()->addDays(120)->toDateString(),
        'status' => 'approved',
    ]);
    EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $passportType->id,
        'document_number' => 'PASS-NO-EXPIRY',
        'expiry_date' => null,
        'status' => 'approved',
    ]);
    $otherDoc = EmployeeDocument::query()->create([
        'employee_id' => $otherEmployee->id,
        'document_type_id' => $passportType->id,
        'document_number' => 'PASS-OTHER',
        'expiry_date' => $today->copy()->addDays(10)->toDateString(),
        'status' => 'approved',
    ]);

    $this->getJson(route('api.v1.document-reminders.index'))->assertUnauthorized();

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.document-reminders.index'))
        ->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.pagination.total', 3)
        ->assertJsonPath('data.reminders.0.id', $expiredDoc->id)
        ->assertJsonPath('data.reminders.0.urgency', 'expired')
        ->assertJsonPath('data.reminders.1.id', $criticalDoc->id)
        ->assertJsonPath('data.reminders.1.urgency', 'critical')
        ->assertJsonPath('data.reminders.2.id', $warningDoc->id)
        ->assertJsonPath('data.reminders.2.urgency', 'warning');

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.document-reminders.index', ['filter' => 'expired']))
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.reminders.0.id', $expiredDoc->id);

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.document-reminders.index', ['filter' => 'critical']))
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.reminders.0.id', $criticalDoc->id);

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.document-reminders.index', ['filter' => 'warning']))
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.reminders.0.id', $warningDoc->id);

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.document-reminders.index', ['search' => 'VISA-CRIT']))
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.reminders.0.id', $criticalDoc->id);

    // Searching by another employee's document number or name must not leak their reminder
    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.document-reminders.index', ['search' => 'PASS-OTHER']))
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 0);

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.document-reminders.index', ['filter' => 'invalid']))
        ->assertStatus(422);

    // HR reminders endpoint still returns all employees' reminders
    $hr = createHrmsLoginUser('hr');
    $this->actingAs($hr, 'sanctum')
        ->getJson(route('api.v1.hr.document-reminders.index'))
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 4)
        ->assertJsonFragment(['id' => $otherDoc->id]);
});

test('document reminder filters api returns filter options for employee and hr', function () {
    $user = SalesCrmUser::query()->create([
        'name' => 'Filter Employee',
        'email' => 'filter.emp@example.com',
        'password' => Hash::make('Password123!'),
    ]);

    $this->getJson(route('api.v1.document-reminders.filters'))->assertUnauthorized();
    $this->getJson(route('api.v1.hr.document-reminders.filters'))->assertUnauthorized();

    $expectedFilters = [
        ['value' => 'critical', 'label' => 'Urgent (< 30 Days)'],
        ['value' => 'warning', 'label' => 'Upcoming (< 90 Days)'],
        ['value' => 'expired', 'label' => 'Already Expired'],
    ];

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.document-reminders.filters'))
        ->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.filters', $expectedFilters);

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.hr.document-reminders.filters'))
        ->assertForbidden();

    $hr = createHrmsLoginUser('hr');

    $this->actingAs($hr, 'sanctum')
        ->getJson(route('api.v1.hr.document-reminders.filters'))
        ->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.filters', $expectedFilters);
});

test('admin can soft delete an hr policy document and exclude it from all policy listings while preserving files', function () {
    $admin = createHrmsLoginUser('admin');
    $regularUser = SalesCrmUser::query()->create([
        'name' => 'Regular Policy User',
        'email' => 'regular.policy@example.com',
        'password' => Hash::make('Password123!'),
    ]);
    $employee = Employee::query()->create([
        'user_id' => $regularUser->id,
        'emp_num' => 'EMP-POLICY-DELETE-001',
        'designation' => 'Analyst',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    $policyType = DocumentType::query()->where('document_code', 'hr_policy')->firstOrFail();
    $leavePolicyType = DocumentType::query()->where('document_code', 'leave_policy')->firstOrFail();
    $passportType = DocumentType::query()->where('document_code', 'passport')->firstOrFail();

    $storedPath = UploadedFile::fake()->create('hr-policy-2026.pdf', 200, 'application/pdf')
        ->store('company_policies', 's3');

    $policy = EmployeeDocument::query()->create([
        'employee_id' => 0,
        'document_type_id' => $policyType->id,
        'document_title' => 'HR Policy 2026',
        'current_version' => '1.0',
        'status' => 'approved',
        'created_by' => $admin->id,
    ]);

    $activePolicy = EmployeeDocument::query()->create([
        'employee_id' => 0,
        'document_type_id' => $leavePolicyType->id,
        'document_title' => 'Leave Policy 2026',
        'current_version' => '1.0',
        'status' => 'approved',
        'created_by' => $admin->id,
    ]);

    $policyFile = EmployeeDocumentFile::query()->create([
        'employee_document_id' => $policy->id,
        'version_no' => '1.0',
        'file_path' => $storedPath,
        'uploaded_by' => $admin->id,
        'uploaded_date' => now(),
    ]);

    $personalDoc = EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $passportType->id,
        'document_title' => 'Employee Passport',
        'status' => 'approved',
    ]);

    $this->delete(route('hr-policies.destroy', $policy))->assertRedirect(route('login'));

    $this->actingAs($regularUser)
        ->delete(route('hr-policies.destroy', $policy))
        ->assertRedirect(route('login'));

    expect(EmployeeDocument::query()->whereKey($policy->id)->exists())->toBeTrue();

    $this->actingAs($admin)
        ->delete(route('hr-policies.destroy', $personalDoc))
        ->assertNotFound();

    expect(EmployeeDocument::query()->whereKey($personalDoc->id)->exists())->toBeTrue();

    $this->actingAs($admin)
        ->from(route('hr-policies.index'))
        ->delete(route('hr-policies.destroy', $policy))
        ->assertRedirect(route('hr-policies.index'))
        ->assertSessionHas('toast.message', 'Policy document deleted successfully.');

    $trashedPolicy = EmployeeDocument::withTrashed()->find($policy->id);

    expect($trashedPolicy)->not->toBeNull()
        ->and($trashedPolicy?->trashed())->toBeTrue()
        ->and($trashedPolicy?->status)->toBe('approved')
        ->and(EmployeeDocument::query()->whereKey($policy->id)->exists())->toBeFalse()
        ->and(EmployeeDocumentFile::query()->whereKey($policyFile->id)->exists())->toBeTrue()
        ->and(Storage::disk('s3')->exists($storedPath))->toBeTrue();

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('hr-policies.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('hr-policies/index')
            ->where('policies.data', fn ($policies) => collect($policies)->pluck('id')->all() === [$activePolicy->id]));

    $employeeToken = $regularUser->createToken('test')->plainTextToken;
    $this->withToken($employeeToken)
        ->getJson('/api/v1/documents/policies')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.policies.0.id', $activePolicy->id);

    $this->withToken($employeeToken)
        ->getJson('/api/v1/documents?category_code=hr_docs')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.documents.0.id', $activePolicy->id);

    $adminToken = $admin->createToken('test')->plainTextToken;
    $this->withToken($adminToken)
        ->getJson('/api/v1/hr/documents/policies')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.policies.0.id', $activePolicy->id);

    $this->withToken($adminToken)
        ->getJson('/api/v1/hr/documents?category_code=hr_docs')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.documents.0.id', $activePolicy->id);
});

test('document fileUrl falls back to public disk when s3 bucket is empty outside production', function () {
    Storage::forgetDisk('s3');
    Storage::fake('public');

    config([
        'filesystems.disks.s3.bucket' => '',
        'filesystems.disks.s3.region' => 'us-east-1',
        'filesystems.disks.s3.key' => 'test-key',
        'filesystems.disks.s3.secret' => 'test-secret',
    ]);

    $missingFile = new EmployeeDocumentFile([
        'file_path' => 'company_policies/missing.pdf',
    ]);

    expect(EmployeeDocumentFile::usesLocalFallbackDisk())->toBeTrue()
        ->and($missingFile->fileUrl())->toBeNull();

    $storedPublicPath = UploadedFile::fake()->create('policy.pdf', 100, 'application/pdf')
        ->store('company_policies', 'public');

    $publicFile = new EmployeeDocumentFile([
        'file_path' => $storedPublicPath,
    ]);

    expect($publicFile->fileUrl())->toBe(Storage::disk('public')->url($storedPublicPath));

    app()->detectEnvironment(fn () => 'production');
    try {
        expect(EmployeeDocumentFile::usesLocalFallbackDisk())->toBeFalse()
            ->and(fn () => $publicFile->fileUrl())->toThrow(InvalidArgumentException::class);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});
