<?php

use App\Models\Event;
use App\Models\EventType;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\Notifications\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    DB::connection('salescrm')->table('model_has_roles')->delete();
    DB::connection('salescrm')->table('personal_access_tokens')->delete();
    DB::connection('salescrm')->table('employees')->delete();
    DB::connection('salescrm')->table('users')->delete();
});

test('hr home api requires authentication and hr, admin, or finance role', function (): void {
    $this->getJson('/api/v1/hr/home')->assertUnauthorized();

    $regularUser = SalesCrmUser::factory()->create([
        'password' => Hash::make('Password123!'),
    ]);

    Sanctum::actingAs($regularUser);
    $this->getJson('/api/v1/hr/home')->assertForbidden();
});

test('hr home api returns dashboard overview and role-scoped unread notification count', function (): void {
    $hrUser = createHrmsLoginUser('hr', ['name' => 'HR Home User']);
    $financeUser = createHrmsLoginUser('finance', ['name' => 'Finance Home User']);
    $employeeUser = SalesCrmUser::factory()->create([
        'name' => 'Regular Employee',
        'password' => Hash::make('Password123!'),
    ]);

    $unique = Str::upper(Str::random(6));
    $hrEmployee = Employee::query()->create([
        'user_id' => $hrUser->id,
        'emp_num' => "HR-{$unique}",
        'employee_code' => "HR-{$unique}",
        'designation' => 'HR Manager',
        'division' => 'HR',
        'status' => 1,
    ]);
    $regularEmployee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => "EMP-{$unique}",
        'employee_code' => "EMP-{$unique}",
        'designation' => 'Executive',
        'division' => 'Operations',
        'status' => 1,
    ]);

    $eventType = EventType::factory()->create();
    Event::factory()->create([
        'event_type_id' => $eventType->id,
        'title' => 'Quarterly Town Hall',
        'start_datetime' => now()->addDays(2),
        'status' => 'published',
    ]);

    $annual = LeaveType::query()->create([
        'leave_name' => 'Annual Leave',
        'code' => "ANNUAL-{$unique}",
        'is_paid' => true,
        'requires_approval' => true,
        'status' => 1,
    ]);
    $wfh = LeaveType::query()->create([
        'leave_name' => 'Work From Home',
        'code' => "WFH-{$unique}",
        'is_paid' => true,
        'requires_approval' => true,
        'status' => 1,
    ]);

    LeaveRequest::withoutEvents(function () use ($regularEmployee, $annual, $wfh): void {
        LeaveRequest::query()->create([
            'employee_id' => $regularEmployee->id,
            'leave_type_id' => $annual->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'total_days' => 1,
            'status' => 'applied',
        ]);
        LeaveRequest::query()->create([
            'employee_id' => $regularEmployee->id,
            'leave_type_id' => $wfh->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'total_days' => 1,
            'status' => 'applied',
        ]);
    });

    $notifications = app(NotificationService::class);

    // Personal employee-audience notification for HR user must NOT count in /api/v1/hr/home.
    $notifications->notifyEmployee(
        employee: $hrEmployee,
        event: 'salary.published',
        module: 'salary',
        title: 'Your Salary Available',
        body: 'Your salary statement is ready.',
        entityId: 101,
        route: '/salaries',
    );

    // HR/Admin-only operational notification (Leave).
    $notifications->notifyRoles(
        roles: ['hr', 'admin'],
        event: 'leave.submitted',
        module: 'leave',
        title: 'New Leave Request',
        body: 'Employee submitted leave.',
        entityId: 202,
        route: '/leave-requests/202',
        excludeUserId: $employeeUser->id,
    );

    // HR/Admin/Finance operational notification (Reward).
    $notifications->notifyRoles(
        roles: ['hr', 'admin', 'finance'],
        event: 'reward.submitted',
        module: 'reward',
        title: 'New Reward Claim',
        body: 'Employee submitted reward claim.',
        entityId: 303,
        route: '/rewards',
        excludeUserId: $employeeUser->id,
    );

    Sanctum::actingAs($hrUser);
    $this->getJson('/api/v1/hr/home')
        ->assertSuccessful()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonPath('data.stats.employees.active', 2)
        ->assertJsonPath('data.stats.pending_leave_requests', 2)
        ->assertJsonPath('data.unread_notifications_count', 2)
        ->assertJsonStructure([
            'data' => [
                'stats' => [
                    'employees' => ['active', 'inactive', 'total'],
                    'organisations',
                    'departments',
                    'pending_leave_requests',
                    'documents' => ['awaiting_review', 'expiring_soon', 'expired'],
                    'pending_asset_requests',
                    'pending_visits',
                    'pending_rewards',
                    'pending_ideas',
                ],
                'charts' => [
                    'leave_by_status',
                    'leave_by_month',
                    'employees_by_division',
                    'documents_by_type',
                ],
                'upcoming_events',
                'expiring_documents',
                'recent_leave_requests',
                'unread_notifications_count',
            ],
        ]);

    // Existing employee /api/v1/home remains intact and only counts employee-audience notifications.
    $this->getJson('/api/v1/home')
        ->assertSuccessful()
        ->assertJsonPath('data.unread_notifications_count', 1);

    // Finance excludes WFH from leave counts and only counts finance-targeted HR notifications.
    Sanctum::actingAs($financeUser);
    $this->getJson('/api/v1/hr/home')
        ->assertSuccessful()
        ->assertJsonPath('data.stats.pending_leave_requests', 1)
        ->assertJsonPath('data.unread_notifications_count', 1);

    // Existing HR notification endpoints remain intact.
    $this->getJson('/api/v1/hr/notifications/unread-count')
        ->assertSuccessful()
        ->assertJsonPath('data.unread_count', 1);
});
