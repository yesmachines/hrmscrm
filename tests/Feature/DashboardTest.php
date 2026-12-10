<?php

use App\Models\Event;
use App\Models\EventType;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = createHrmsLoginUser('admin');
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard exposes overview stats and chart data', function () {
    $this->actingAs(createHrmsLoginUser('admin'));

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('stats.employees')
            ->has('stats.documents')
            ->has('charts.leave_by_status', 4)
            ->has('charts.leave_by_month.months', 12)
            ->has('upcoming_events')
            ->has('expiring_documents')
            ->has('recent_leave_requests'));
});

test('dashboard lists upcoming events before the most recent past ones', function () {
    $this->actingAs(createHrmsLoginUser('admin'));
    $type = EventType::factory()->create();

    Event::factory()->create(['event_type_id' => $type->id, 'title' => 'Past Offsite', 'start_datetime' => now()->subDays(5)]);
    Event::factory()->create(['event_type_id' => $type->id, 'title' => 'Later Town Hall', 'start_datetime' => now()->addDays(10)]);
    Event::factory()->create(['event_type_id' => $type->id, 'title' => 'Sooner Workshop', 'start_datetime' => now()->addDays(2)]);
    Event::factory()->create(['event_type_id' => $type->id, 'title' => 'Draft Event', 'start_datetime' => now()->addDay(), 'status' => 'draft']);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('upcoming_events', 3)
            ->where('upcoming_events.0.title', 'Sooner Workshop')
            ->where('upcoming_events.0.is_upcoming', true)
            ->where('upcoming_events.1.title', 'Later Town Hall')
            ->where('upcoming_events.2.title', 'Past Offsite')
            ->where('upcoming_events.2.is_upcoming', false));
});

test('dashboard leave stats include work from home for admins but not finance users', function () {
    $annual = LeaveType::query()->create(['leave_name' => 'Annual Leave', 'code' => 'ANNUAL', 'is_paid' => true, 'requires_approval' => true, 'status' => 1]);
    $workFromHome = LeaveType::query()->create(['leave_name' => 'Work From Home', 'code' => 'WFH', 'is_paid' => true, 'requires_approval' => true, 'status' => 1]);

    LeaveRequest::withoutEvents(function () use ($annual, $workFromHome): void {
        foreach ([[$annual, 'applied'], [$annual, 'rejected'], [$workFromHome, 'applied']] as [$type, $status]) {
            LeaveRequest::query()->create([
                'employee_id' => 1,
                'leave_type_id' => $type->id,
                'start_date' => now()->toDateString(),
                'end_date' => now()->toDateString(),
                'total_days' => 1,
                'status' => $status,
            ]);
        }
    });

    $this->actingAs(createHrmsLoginUser('admin'));
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.pending_leave_requests', 2)
            ->where('charts.leave_by_status.0.value', 2)
            ->where('charts.leave_by_status.2.value', 1)
            ->has('recent_leave_requests', 3));

    $this->actingAs(createHrmsLoginUser('finance'));
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.pending_leave_requests', 1)
            ->where('charts.leave_by_status.0.value', 1)
            ->has('recent_leave_requests', 2));
});
