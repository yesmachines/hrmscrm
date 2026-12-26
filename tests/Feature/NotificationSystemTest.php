<?php

use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\DeviceToken;
use App\Models\DocumentCategory;
use App\Models\DocumentReminder;
use App\Models\DocumentType;
use App\Models\EmployeeDocument;
use App\Models\HrmsNotification;
use App\Models\Idea;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\MonthlySalary;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Models\SocialPost;
use App\Services\BenefitApprovalService;
use App\Services\MonthlySalaryService;
use App\Services\Notifications\NotificationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\SendReport;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    DB::connection('salescrm')->table('model_has_roles')->delete();
    DB::connection('salescrm')->table('personal_access_tokens')->delete();
    DB::connection('salescrm')->table('employees')->delete();
    DB::connection('salescrm')->table('users')->delete();
});

function createEmployeeWithUser(string $name, ?string $role = null): array
{
    $user = $role !== null
        ? createHrmsLoginUser($role, ['name' => $name])
        : SalesCrmUser::factory()->create([
            'name' => $name,
            'password' => Hash::make('Password123!'),
        ]);

    $unique = Str::upper(Str::random(6));
    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'emp_num' => "EMP-{$unique}",
        'employee_code' => "CODE-{$unique}",
        'phone' => '+97150'.random_int(1000000, 9999999),
        'designation' => 'Executive',
        'division' => 'Operations',
        'status' => 1,
    ]);

    return [$user, $employee];
}

test('strictly isolates employee notifications from hr, finance, and admin lists and vice versa', function (): void {
    [$hrUser, $hrEmployee] = createEmployeeWithUser('HR User', 'hr');
    [$financeUser] = createEmployeeWithUser('Finance User', 'finance');
    [$adminUser] = createEmployeeWithUser('Admin User', 'admin');
    [$regularUser, $regularEmployee] = createEmployeeWithUser('Regular Employee');

    $service = app(NotificationService::class);

    // Employee-side notification sent to HR user's personal employee record.
    $service->notifyEmployee(
        employee: $hrEmployee,
        event: 'salary.published',
        module: 'salary',
        title: 'Your Salary Available',
        body: 'Your December salary is ready.',
        entityId: 101,
        route: '/salaries',
    );

    // Employee-side notification sent to regular employee.
    $service->notifyEmployee(
        employee: $regularEmployee,
        event: 'leave.approved',
        module: 'leave',
        title: 'Leave Approved',
        body: 'Your leave was approved.',
        entityId: 202,
        route: '/leave-requests/202',
    );

    // HR/Admin-only operational notification (Leave request).
    $service->notifyRoles(
        roles: ['hr', 'admin'],
        event: 'leave.submitted',
        module: 'leave',
        title: 'New Leave Request',
        body: 'Regular Employee submitted leave.',
        entityId: 202,
        route: '/leave-requests/202',
        excludeUserId: $regularUser->id,
    );

    // Reward claim notification targeted to HR, Admin, and Finance.
    $service->notifyRoles(
        roles: ['hr', 'admin', 'finance'],
        event: 'reward.submitted',
        module: 'reward',
        title: 'New Reward Claim',
        body: 'Regular Employee submitted reward claim.',
        entityId: 303,
        route: '/rewards',
        excludeUserId: $regularUser->id,
    );

    // 1. Web Admin /notifications for HR sees ONLY HR-audience items (NOT HR's own personal salary alert).
    $this->actingAs($hrUser)
        ->get(route('notifications.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('notifications/index')
            ->where('unreadCount', 2)
            ->has('notifications.data', 2)
            ->where('notifications.data.0.recipient_type', 'hr'));

    // 2. Web Admin /notifications for Finance sees ONLY Finance-targeted item (Reward, NOT Leave).
    $this->actingAs($financeUser)
        ->get(route('notifications.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('notifications/index')
            ->where('unreadCount', 1)
            ->has('notifications.data', 1)
            ->where('notifications.data.0.module', 'reward'));

    // 3. Mobile Employee API for HR user returns ONLY their personal employee notification (NOT HR queue).
    Sanctum::actingAs($hrUser);
    $this->getJson('/api/v1/notifications')
        ->assertSuccessful()
        ->assertJsonPath('data.unread_count', 1)
        ->assertJsonCount(1, 'data.notifications')
        ->assertJsonPath('data.notifications.0.recipient_type', 'employee')
        ->assertJsonPath('data.notifications.0.type', 'salary.published')
        ->assertJsonPath('data.notifications.0.employee_id', $hrEmployee->id)
        ->assertJsonPath('data.notifications.0.module', 'salary');

    // 4. Mobile HR API for HR user returns ONLY HR-audience notifications.
    $this->getJson('/api/v1/hr/notifications')
        ->assertSuccessful()
        ->assertJsonPath('data.unread_count', 2)
        ->assertJsonCount(2, 'data.notifications');

    // 5. Regular employee cannot access HR notifications API and only sees their own employee notifications.
    Sanctum::actingAs($regularUser);
    $this->getJson('/api/v1/hr/notifications')->assertForbidden();
    $this->getJson('/api/v1/notifications')
        ->assertSuccessful()
        ->assertJsonPath('data.unread_count', 1)
        ->assertJsonCount(1, 'data.notifications')
        ->assertJsonPath('data.notifications.0.title', 'Leave Approved');

    // 6. Regular employee cannot mark another user's notification read.
    $hrNotificationId = HrmsNotification::query()
        ->where('notifiable_id', $hrUser->id)
        ->where('recipient_type', 'hr')
        ->value('id');

    $this->postJson("/api/v1/notifications/{$hrNotificationId}/read")->assertNotFound();

    // 7. Admin sees both HR/Admin operational notifications.
    $this->actingAs($adminUser)
        ->get(route('notifications.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('unreadCount', 2));
});

test('registers device tokens via login, sends multicast FCM push, prunes stale tokens, and unregisters on logout', function (): void {
    [$user, $employee] = createEmployeeWithUser('Push Employee');

    $loginResponse = $this->postJson('/api/v1/login', [
        'phone' => $employee->phone,
        'password' => 'Password123!',
        'device_name' => 'Pixel 9',
        'fcm_token' => 'valid-fcm-token',
    ])->assertSuccessful();

    $accessToken = (string) $loginResponse->json('data.access_token');

    expect(DeviceToken::query()->where('token', 'valid-fcm-token')->value('platform'))->toBeNull();

    DeviceToken::query()->create([
        'user_id' => $user->id,
        'token' => 'stale-fcm-token',
        'platform' => 'ios',
    ]);

    $messaging = Mockery::mock(Messaging::class);
    $messaging->shouldReceive('sendMulticast')
        ->once()
        ->withArgs(function ($message, array $tokens): bool {
            return in_array('valid-fcm-token', $tokens, true)
                && in_array('stale-fcm-token', $tokens, true);
        })
        ->andReturn(MulticastSendReport::withItems([
            SendReport::success(MessageTarget::with(MessageTarget::TOKEN, 'valid-fcm-token'), ['name' => 'projects/test/messages/1']),
            SendReport::failure(MessageTarget::with(MessageTarget::TOKEN, 'stale-fcm-token'), new NotFound('Requested entity was not found.')),
        ]));

    $this->app->instance(Messaging::class, $messaging);

    app(NotificationService::class)->notifyEmployee(
        employee: $employee,
        event: 'benefit.approved',
        module: 'benefit',
        title: 'Benefit Approved',
        body: 'Your medical claim was approved.',
        entityId: 55,
        route: '/benefit-requests/55',
    );

    expect(DeviceToken::query()->where('token', 'valid-fcm-token')->exists())->toBeTrue()
        ->and(DeviceToken::query()->where('token', 'stale-fcm-token')->exists())->toBeFalse();

    $this->withToken($accessToken)
        ->postJson('/api/v1/logout', ['fcm_token' => 'valid-fcm-token'])
        ->assertSuccessful();

    expect(DeviceToken::query()->where('user_id', $user->id)->count())->toBe(0);
});

test('supports mark as read, mark all as read, and unread count in home and api', function (): void {
    [$user, $employee] = createEmployeeWithUser('Reader Employee');

    $service = app(NotificationService::class);
    $service->notifyEmployee($employee, 'leave.approved', 'leave', 'Leave 1', 'Approved 1', 1);
    $service->notifyEmployee($employee, 'salary.published', 'salary', 'Salary 1', 'Ready 1', 2);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/home')
        ->assertSuccessful()
        ->assertJsonPath('data.unread_notifications_count', 2);

    $firstId = HrmsNotification::query()
        ->where('notifiable_id', $user->id)
        ->where('recipient_type', 'employee')
        ->value('id');

    $this->postJson("/api/v1/notifications/{$firstId}/read")
        ->assertSuccessful()
        ->assertJsonPath('data.unread_count', 1);

    $this->postJson('/api/v1/notifications/read-all')
        ->assertSuccessful()
        ->assertJsonPath('data.marked_count', 1)
        ->assertJsonPath('data.unread_count', 0);

    $this->getJson('/api/v1/home')
        ->assertSuccessful()
        ->assertJsonPath('data.unread_notifications_count', 0);
});

test('salary drafts do not notify, while activating drafts notifies affected employees', function (): void {
    $finance = createHrmsLoginUser('finance');
    [$employeeUser, $employee] = createEmployeeWithUser('Salary Employee');

    $salaryService = app(MonthlySalaryService::class);
    $draft = $salaryService->save(
        values: [
            'employee_id' => $employee->emp_num,
            'salary_month' => '2026-12-01',
            'gross_salary' => 8000,
            'total_deductions' => 500,
            'net_salary' => 7500,
            'currency' => 'AED',
        ],
        actorId: $finance->id,
        actorName: $finance->name,
        status: MonthlySalary::STATUS_DRAFT,
    );

    expect(HrmsNotification::query()->count())->toBe(0);

    $salaryService->activateDrafts([$draft->id], $finance->id, $finance->name);

    $notification = HrmsNotification::query()
        ->where('notifiable_id', $employeeUser->id)
        ->where('recipient_type', 'employee')
        ->sole();

    expect($notification->module)->toBe('salary')
        ->and($notification->type)->toBe('salary.published')
        ->and($notification->employee_id)->toBe($employee->id)
        ->and($notification->data['event'])->toBe('salary.published');
});

test('idea submission creates DB-only HR notification and idea status update notifies employee', function (): void {
    [$hrUser] = createEmployeeWithUser('Idea HR', 'hr');
    [$empUser, $employee] = createEmployeeWithUser('Idea Employee');

    DeviceToken::query()->create([
        'user_id' => $hrUser->id,
        'token' => 'hr-device-token',
        'platform' => 'android',
    ]);

    $messaging = Mockery::mock(Messaging::class);
    $messaging->shouldNotReceive('sendMulticast');
    $this->app->instance(Messaging::class, $messaging);

    Sanctum::actingAs($empUser);
    $this->postJson('/api/v1/ideas', [
        'title' => 'Green Commute',
        'description' => 'Carpool incentives',
    ])->assertCreated();

    $hrNotification = HrmsNotification::query()
        ->where('notifiable_id', $hrUser->id)
        ->where('recipient_type', 'hr')
        ->sole();

    expect($hrNotification->module)->toBe('idea')
        ->and($hrNotification->type)->toBe('idea.submitted')
        ->and($hrNotification->employee_id)->toBe($employee->id)
        ->and($hrNotification->data['event'])->toBe('idea.submitted');

    $idea = Idea::query()->sole();
    $this->actingAs($hrUser)
        ->post(route('ideas.update-status', $idea), [
            'status' => 'approved',
            'remarks' => 'Great initiative',
        ])
        ->assertRedirect();

    $empNotification = HrmsNotification::query()
        ->where('notifiable_id', $empUser->id)
        ->where('recipient_type', 'employee')
        ->sole();

    expect($empNotification->module)->toBe('idea')
        ->and($empNotification->type)->toBe('idea.status_updated')
        ->and($empNotification->employee_id)->toBe($employee->id)
        ->and($empNotification->data['event'])->toBe('idea.status_updated');
});

test('social reactions do not create notifications, while social moderation notifies author', function (): void {
    $admin = createHrmsLoginUser('admin');
    [$authorUser, $authorEmployee] = createEmployeeWithUser('Post Author');
    [$reactorUser] = createEmployeeWithUser('Reactor Employee');

    $post = SocialPost::query()->create([
        'posted_by' => $authorEmployee->id,
        'content' => 'Company picnic photos!',
        'status' => 'published',
    ]);

    Sanctum::actingAs($reactorUser);
    $this->postJson("/api/v1/socials/{$post->id}/react", ['reaction' => 'like'])
        ->assertSuccessful();

    expect(HrmsNotification::query()->count())->toBe(0);

    $this->actingAs($admin)
        ->post(route('socials.update-status', $post), ['status' => 'hidden'])
        ->assertRedirect();

    $notification = HrmsNotification::query()
        ->where('notifiable_id', $authorUser->id)
        ->where('recipient_type', 'employee')
        ->sole();

    expect($notification->module)->toBe('social')
        ->and($notification->type)->toBe('social.moderated')
        ->and($notification->employee_id)->toBe($authorEmployee->id)
        ->and($notification->data['event'])->toBe('social.moderated');
});

test('benefit approval and payout notify the employee', function (): void {
    $hr = createHrmsLoginUser('hr');
    [$empUser, $employee] = createEmployeeWithUser('Benefit Employee');

    $organisation = Organisation::query()->create([
        'org_name' => 'Benefit Notification Org',
        'short_name' => 'BNO-'.Str::upper(Str::random(4)),
        'status' => 1,
    ]);
    $benefitType = BenefitType::factory()->create([
        'organisation_id' => $organisation->id,
        'allowed_documents' => ['invoice'],
    ]);
    $benefitRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $benefitType->id,
        'employee_id' => $employee->id,
        'status' => 'submitted',
    ]);

    $approvalService = app(BenefitApprovalService::class);
    $approvalService->approve($benefitRequest, $hr->id, '450.00', 'AED', 'Verified');
    $approvalService->complete($benefitRequest, $hr->id);

    $events = HrmsNotification::query()
        ->where('notifiable_id', $empUser->id)
        ->where('recipient_type', 'employee')
        ->get()
        ->pluck('data.event')
        ->all();

    expect($events)->toEqualCanonicalizing(['benefit.approved', 'benefit.paid']);
});

test('document expiry command sends milestone reminder once without duplicating', function (): void {
    $this->travelTo(Carbon::parse('2026-12-01'));

    [$hrUser] = createEmployeeWithUser('Doc HR', 'hr');
    [$empUser, $employee] = createEmployeeWithUser('Expiring Doc Employee');

    $category = DocumentCategory::query()->create([
        'category_name' => 'Identity',
        'short_code' => 'identity',
        'status' => 1,
    ]);
    $docType = DocumentType::query()->create([
        'category_id' => $category->id,
        'document_name' => 'Passport',
        'document_code' => 'passport',
        'requires_reminder' => true,
        'requires_hr_approval' => true,
    ]);
    $doc = EmployeeDocument::query()->create([
        'employee_id' => $employee->id,
        'document_type_id' => $docType->id,
        'document_title' => 'Employee Passport',
        'expiry_date' => '2026-12-05',
        'status' => 'approved',
        'created_by' => $empUser->id,
    ]);

    $this->artisan('documents:send-expiry-reminders')->assertSuccessful();

    expect(HrmsNotification::query()->where('notifiable_id', $empUser->id)->where('recipient_type', 'employee')->count())->toBe(1)
        ->and(HrmsNotification::query()->where('notifiable_id', $hrUser->id)->where('recipient_type', 'hr')->count())->toBe(1)
        ->and(DocumentReminder::query()->where('employee_document_id', $doc->id)->where('days_before', 7)->whereNotNull('notification_sent')->exists())->toBeTrue();

    // Running again on the same milestone must not duplicate reminders.
    $this->artisan('documents:send-expiry-reminders')->assertSuccessful();

    expect(HrmsNotification::query()->where('notifiable_id', $empUser->id)->where('recipient_type', 'employee')->count())->toBe(1)
        ->and(HrmsNotification::query()->where('notifiable_id', $hrUser->id)->where('recipient_type', 'hr')->count())->toBe(1);
});

test('leave submission on behalf and approval with handover notify employee and cover colleague', function (): void {
    [$hrUser] = createEmployeeWithUser('Leave HR', 'hr');
    [$empUser, $employee] = createEmployeeWithUser('Leave Applicant');
    [$coverUser, $coverEmployee] = createEmployeeWithUser('Cover Colleague');

    $leaveType = LeaveType::query()->create([
        'leave_name' => 'Casual Leave',
        'code' => 'CL',
        'is_paid' => 1,
        'requires_attachment' => 0,
        'requires_approval' => 1,
        'requires_handover' => 0,
        'max_days' => 14,
        'status' => 1,
    ]);

    $this->actingAs($hrUser)
        ->post(route('leave-requests.store'), [
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2026-12-26',
            'end_date' => '2026-12-27',
            'total_days' => 2,
            'status' => 'applied',
            'remarks' => 'Year-end break',
            'handover_person_id' => $coverEmployee->id,
            'handover_description' => 'Handle client tickets',
        ])
        ->assertRedirect(route('leave-requests.index'));

    $leave = LeaveRequest::query()->sole();

    expect(HrmsNotification::query()->where('notifiable_id', $empUser->id)->where('recipient_type', 'employee')->count())->toBe(1)
        ->and(HrmsNotification::query()->where('notifiable_id', $coverUser->id)->where('recipient_type', 'employee')->count())->toBe(0);

    $this->actingAs($hrUser)
        ->put(route('leave-requests.update', $leave), [
            'status' => 'approved',
            'remarks' => 'Approved',
        ])
        ->assertRedirect();

    expect(HrmsNotification::query()->where('notifiable_id', $empUser->id)->where('recipient_type', 'employee')->count())->toBe(2)
        ->and(HrmsNotification::query()->where('notifiable_id', $coverUser->id)->where('recipient_type', 'employee')->count())->toBe(1);
});

test('exposes centralized notification recipient types, modules, and types via meta endpoints', function (): void {
    $hrUser = createHrmsLoginUser('hr');
    [$empUser] = createEmployeeWithUser('Meta Employee');

    Sanctum::actingAs($empUser);
    $this->getJson('/api/v1/notifications/meta')
        ->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'recipient_types' => [['value', 'label']],
                'modules' => [['value', 'label']],
                'types' => [['value', 'label', 'module', 'recipient_type']],
            ],
        ])
        ->assertJsonFragment(['value' => 'letter.approved', 'module' => 'letter', 'recipient_type' => 'employee'])
        ->assertJsonMissing(['value' => 'letter.submitted']);

    $this->getJson('/api/v1/hr/notifications/meta')->assertForbidden();

    Sanctum::actingAs($hrUser);
    $this->getJson('/api/v1/hr/notifications/meta')
        ->assertSuccessful()
        ->assertJsonFragment(['value' => 'letter.submitted', 'module' => 'letter', 'recipient_type' => 'hr'])
        ->assertJsonMissing(['value' => 'letter.approved']);
});

test('rolled back transactions do not store notifications or send FCM push', function (): void {
    $hr = createHrmsLoginUser('hr');
    [$empUser, $employee] = createEmployeeWithUser('Rollback Employee');

    DeviceToken::query()->create([
        'user_id' => $empUser->id,
        'token' => 'rollback-test-token',
        'platform' => 'android',
    ]);

    $messaging = Mockery::mock(Messaging::class);
    $messaging->shouldNotReceive('sendMulticast');
    $this->app->instance(Messaging::class, $messaging);

    $organisation = Organisation::query()->create([
        'org_name' => 'Rollback Org',
        'short_name' => 'RBO-'.Str::upper(Str::random(4)),
        'status' => 1,
    ]);
    $benefitType = BenefitType::factory()->create([
        'organisation_id' => $organisation->id,
        'allowed_documents' => ['approved claim form'],
    ]);
    $benefitRequest = BenefitRequest::factory()->create([
        'benefit_type_id' => $benefitType->id,
        'employee_id' => $employee->id,
        'status' => 'submitted',
    ]);

    // Approval fails inside transaction because required approved claim form is missing.
    expect(fn () => app(BenefitApprovalService::class)->approve(
        $benefitRequest,
        $hr->id,
        '250.00',
        'AED',
        null,
    ))->toThrow(ValidationException::class);

    expect(HrmsNotification::query()->count())->toBe(0);
});
