<?php

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Idea;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $previousUserIds = DB::connection('salescrm')
        ->table('users')
        ->where('email', 'like', 'home.api.%')
        ->pluck('id');

    if ($previousUserIds->isNotEmpty()) {
        DB::connection('salescrm')
            ->table('personal_access_tokens')
            ->whereIn('tokenable_id', $previousUserIds)
            ->where('tokenable_type', SalesCrmUser::class)
            ->delete();

        DB::connection('salescrm')
            ->table('employees')
            ->whereIn('user_id', $previousUserIds)
            ->delete();

        DB::connection('salescrm')
            ->table('users')
            ->whereIn('id', $previousUserIds)
            ->delete();
    }

    $this->apiUser = SalesCrmUser::query()->create([
        'name' => 'Home API User',
        'email' => 'home.api.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);

    $this->employee = Employee::query()->create([
        'user_id' => $this->apiUser->id,
        'emp_num' => 'HOME-'.uniqid(),
        'designation' => 'Team Member',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    $this->token = $this->apiUser->createToken('test')->plainTextToken;
});

test('home dashboard requires authentication', function () {
    $this->getJson('/api/v1/home')->assertUnauthorized();
});

test('home dashboard returns card data scoped to the authenticated employee', function () {
    $type = EventType::factory()->create();
    $today = now()->startOfDay();

    foreach ([
        ['title' => 'Today First', 'hour' => 9],
        ['title' => 'Today Second', 'hour' => 10],
        ['title' => 'Today Third', 'hour' => 11],
    ] as $eventData) {
        Event::factory()->create([
            'event_type_id' => $type->id,
            'title' => $eventData['title'],
            'start_datetime' => $today->copy()->setTime($eventData['hour'], 0),
            'show_dashboard' => true,
            'status' => 'published',
        ]);
    }

    Event::factory()->create([
        'event_type_id' => $type->id,
        'title' => 'Draft Today',
        'start_datetime' => $today->copy()->setTime(8, 0),
        'show_dashboard' => true,
        'status' => 'draft',
    ]);

    foreach ([
        ['title' => 'Upcoming First', 'days' => 1],
        ['title' => 'Upcoming Second', 'days' => 2],
        ['title' => 'Upcoming Third', 'days' => 3],
    ] as $eventData) {
        Event::factory()->create([
            'event_type_id' => $type->id,
            'title' => $eventData['title'],
            'start_datetime' => now()->addDays($eventData['days'])->setTime(9, 0),
            'show_dashboard' => true,
            'status' => 'published',
        ]);
    }

    $firstLeaveType = LeaveType::query()->create([
        'leave_name' => 'Annual Leave',
        'code' => 'HOME-ANNUAL-'.uniqid(),
        'status' => 1,
    ]);
    $secondLeaveType = LeaveType::query()->create([
        'leave_name' => 'Sick Leave',
        'code' => 'HOME-SICK-'.uniqid(),
        'status' => 1,
    ]);

    LeaveBalance::query()->create([
        'employee_id' => $this->employee->id,
        'leave_type_id' => $firstLeaveType->id,
        'year' => now()->year,
        'allocated' => 18,
        'carried_forward' => 2,
        'used' => 5,
        'balance' => 15,
    ]);
    LeaveBalance::query()->create([
        'employee_id' => $this->employee->id,
        'leave_type_id' => $secondLeaveType->id,
        'year' => now()->year,
        'allocated' => 10,
        'carried_forward' => 1,
        'used' => 3,
        'balance' => 8,
    ]);
    LeaveBalance::query()->create([
        'employee_id' => $this->employee->id,
        'leave_type_id' => $firstLeaveType->id,
        'year' => now()->subYear()->year,
        'allocated' => 100,
        'carried_forward' => 10,
        'used' => 20,
        'balance' => 90,
    ]);

    $category = AssetCategory::query()->create([
        'category' => 'Home API Device',
        'status' => 1,
    ]);
    $assignedAsset = Asset::query()->create([
        'category_id' => $category->id,
        'referenceno' => 'HOME-'.uniqid(),
        'asset_name' => 'Assigned Laptop',
    ]);
    $returnedAsset = Asset::query()->create([
        'category_id' => $category->id,
        'referenceno' => 'HOME-'.uniqid(),
        'asset_name' => 'Returned Monitor',
    ]);

    AssetAssignment::query()->create([
        'asset_id' => $assignedAsset->id,
        'assigned_to' => $this->employee->id,
        'assigned_date' => now()->toDateString(),
        'status' => 'Assigned',
    ]);
    AssetAssignment::query()->create([
        'asset_id' => $returnedAsset->id,
        'assigned_to' => $this->employee->id,
        'assigned_date' => now()->toDateString(),
        'status' => 'Returned',
    ]);

    $otherUser = SalesCrmUser::query()->create([
        'name' => 'Home API Other User',
        'email' => 'home.api.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    $otherEmployee = Employee::query()->create([
        'user_id' => $otherUser->id,
        'emp_num' => 'HOME-'.uniqid(),
        'designation' => 'Team Member',
        'division' => 'Operations',
        'status' => 0,
        'has_report' => false,
    ]);

    Visit::query()->create([
        'total_visitors' => 1,
        'visitor_details' => [['name' => 'Visitor One']],
        'company' => 'Example One',
        'contact_no' => '1234567890',
        'email' => 'visitor.one@example.com',
        'purpose' => 'Meeting',
        'location' => 'Office',
        'expected_start_date' => now(),
        'created_by' => $this->employee->id,
        'status' => 'pending',
    ]);
    Visit::query()->create([
        'total_visitors' => 1,
        'visitor_details' => [['name' => 'Visitor Two']],
        'company' => 'Example Two',
        'contact_no' => '1234567890',
        'email' => 'visitor.two@example.com',
        'purpose' => 'Meeting',
        'location' => 'Office',
        'expected_start_date' => now(),
        'created_by' => $this->employee->id,
        'status' => 'completed',
    ]);
    Visit::query()->create([
        'total_visitors' => 1,
        'visitor_details' => [['name' => 'Other Visitor']],
        'company' => 'Other Company',
        'contact_no' => '1234567890',
        'email' => 'visitor.other@example.com',
        'purpose' => 'Meeting',
        'location' => 'Office',
        'expected_start_date' => now(),
        'created_by' => $otherEmployee->id,
        'status' => 'pending',
    ]);

    Idea::query()->create([
        'employee_id' => $this->employee->id,
        'title' => 'Older Idea',
        'status' => 'submitted',
    ]);
    Idea::query()->create([
        'employee_id' => $this->employee->id,
        'title' => 'Newer Idea',
        'status' => 'accepted',
    ]);
    Idea::query()->create([
        'employee_id' => $this->employee->id,
        'title' => 'Newest Idea',
        'status' => 'submitted',
    ]);
    Idea::query()->create([
        'employee_id' => $otherEmployee->id,
        'title' => 'Other Employee Idea',
        'status' => 'submitted',
    ]);

    $activeEmployeeCountBeforeDirectoryUser = Employee::query()->where('status', 1)->count();

    $activeDirectoryUser = SalesCrmUser::query()->create([
        'name' => 'Home API Active Directory User',
        'email' => 'home.api.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);
    Employee::query()->create([
        'user_id' => $activeDirectoryUser->id,
        'emp_num' => 'HOME-'.uniqid(),
        'designation' => 'Team Member',
        'division' => 'Operations',
        'status' => 1,
        'has_report' => false,
    ]);

    $response = $this->withToken($this->token)->getJson('/api/v1/home');

    $response->assertOk()
        ->assertJsonPath('statusCode', 200)
        ->assertJsonCount(2, 'data.events_today')
        ->assertJsonPath('data.events_today.0.title', 'Today First')
        ->assertJsonPath('data.events_today.1.title', 'Today Second')
        ->assertJsonPath('data.leave.total', 31)
        ->assertJsonPath('data.leave.used', 8)
        ->assertJsonPath('data.leave.balance', 23)
        ->assertJsonCount(1, 'data.assets')
        ->assertJsonPath('data.assets.0.asset_name', 'Assigned Laptop')
        ->assertJsonCount(2, 'data.upcoming_events')
        ->assertJsonPath('data.upcoming_events.0.title', 'Upcoming First')
        ->assertJsonPath('data.upcoming_events.1.title', 'Upcoming Second')
        ->assertJsonPath('data.visits.total', 2)
        ->assertJsonCount(2, 'data.ideas')
        ->assertJsonPath('data.ideas.0.title', 'Newest Idea')
        ->assertJsonPath('data.ideas.1.title', 'Newer Idea')
        ->assertJsonPath('data.directory.employee_count', $activeEmployeeCountBeforeDirectoryUser + 1);
});

test('home dashboard returns not found when the authenticated user has no employee record', function () {
    $user = SalesCrmUser::query()->create([
        'name' => 'Home API No Employee',
        'email' => 'home.api.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
        'email_verified_at' => now(),
    ]);

    $this->withToken($user->createToken('test')->plainTextToken)
        ->getJson('/api/v1/home')
        ->assertNotFound()
        ->assertJsonPath('message', 'Employee record not found.');
});
