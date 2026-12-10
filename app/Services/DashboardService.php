<?php

namespace App\Services;

use App\Models\AssetRequest;
use App\Models\EmployeeDocument;
use App\Models\Event;
use App\Models\Idea;
use App\Models\LeaveRequest;
use App\Models\Organisation;
use App\Models\Reward;
use App\Models\SalesCrm\Department;
use App\Models\SalesCrm\Employee;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    private const EVENT_LIMIT = 5;

    private const EXPIRY_WARNING_DAYS = 30;

    /**
     * @return array{
     *     stats: array<string, mixed>,
     *     charts: array<string, mixed>,
     *     upcoming_events: list<array<string, mixed>>,
     *     expiring_documents: list<array<string, mixed>>,
     *     recent_leave_requests: list<array<string, mixed>>
     * }
     */
    public function overview(bool $includeWorkFromHome): array
    {
        $today = Carbon::today();

        return [
            'stats' => $this->stats($today, $includeWorkFromHome),
            'charts' => [
                'leave_by_status' => $this->leaveByStatus($includeWorkFromHome),
                'leave_by_month' => $this->leaveByMonth($today, $includeWorkFromHome),
                'employees_by_division' => $this->employeesByDivision(),
                'documents_by_type' => $this->documentsByType(),
            ],
            'upcoming_events' => $this->events(),
            'expiring_documents' => $this->expiringDocuments($today),
            'recent_leave_requests' => $this->recentLeaveRequests($includeWorkFromHome),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stats(Carbon $today, bool $includeWorkFromHome): array
    {
        $activeEmployees = Employee::query()->where('status', 1)->count();
        $totalEmployees = Employee::query()->count();

        return [
            'employees' => [
                'active' => $activeEmployees,
                'inactive' => $totalEmployees - $activeEmployees,
                'total' => $totalEmployees,
            ],
            'organisations' => Organisation::query()->where('status', 1)->count(),
            'departments' => Department::query()->where('status', 1)->count(),
            'pending_leave_requests' => $this->leaveRequests($includeWorkFromHome)->where('status', 'applied')->count(),
            'documents' => [
                'awaiting_review' => EmployeeDocument::query()->where('status', 'submitted')->count(),
                'expiring_soon' => EmployeeDocument::query()
                    ->whereBetween('expiry_date', [$today->toDateString(), $today->copy()->addDays(self::EXPIRY_WARNING_DAYS)->toDateString()])
                    ->count(),
                'expired' => EmployeeDocument::query()->where('expiry_date', '<', $today->toDateString())->count(),
            ],
            'pending_asset_requests' => AssetRequest::query()->where('status', 'Pending')->count(),
            'pending_visits' => Visit::query()->where('status', 'pending')->count(),
            'pending_rewards' => Reward::query()->where('status', 'pending')->count(),
            'pending_ideas' => Idea::query()->where('status', 'submitted')->count(),
        ];
    }

    /**
     * @return Builder<LeaveRequest>
     */
    private function leaveRequests(bool $includeWorkFromHome): Builder
    {
        return LeaveRequest::query()
            ->when(! $includeWorkFromHome, fn (Builder $query) => $query->withoutWorkFromHome());
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    private function leaveByStatus(bool $includeWorkFromHome): array
    {
        $counts = $this->leaveRequests($includeWorkFromHome)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        return collect(config('params.leave_request.statuses'))
            ->map(fn (string $status): array => [
                'label' => ucfirst($status),
                'value' => (int) ($counts[$status] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{year: int, months: list<array{label: string, value: int}>}
     */
    private function leaveByMonth(Carbon $today, bool $includeWorkFromHome): array
    {
        $counts = $this->leaveRequests($includeWorkFromHome)
            ->whereYear('start_date', $today->year)
            ->select(DB::raw('MONTH(start_date) as month'), DB::raw('count(*) as total'))
            ->groupBy('month')
            ->pluck('total', 'month');

        $months = [];
        foreach (range(1, 12) as $month) {
            $months[] = [
                'label' => Carbon::create($today->year, $month, 1)->format('M'),
                'value' => (int) ($counts[$month] ?? 0),
            ];
        }

        return ['year' => $today->year, 'months' => $months];
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    private function employeesByDivision(): array
    {
        return Employee::query()
            ->where('status', 1)
            ->whereNotNull('division')
            ->where('division', '!=', '')
            ->select('division', DB::raw('count(*) as total'))
            ->groupBy('division')
            ->orderByDesc('total')
            ->limit(6)
            ->get()
            ->map(fn (Employee $employee): array => [
                'label' => (string) $employee->division,
                'value' => (int) $employee->getAttribute('total'),
            ])
            ->all();
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    private function documentsByType(): array
    {
        return EmployeeDocument::query()
            ->join('document_types', 'document_types.id', '=', 'employee_documents.document_type_id')
            ->select('document_types.document_name', DB::raw('count(*) as total'))
            ->groupBy('document_types.document_name')
            ->orderByDesc('total')
            ->limit(6)
            ->get()
            ->map(fn (EmployeeDocument $document): array => [
                'label' => (string) $document->getAttribute('document_name'),
                'value' => (int) $document->getAttribute('total'),
            ])
            ->all();
    }

    /**
     * Upcoming published events first, then the most recent past ones to fill the list.
     *
     * @return list<array<string, mixed>>
     */
    private function events(): array
    {
        $now = now();

        $upcoming = Event::query()
            ->published()
            ->where('start_datetime', '>=', $now)
            ->with('eventType:id,event_name')
            ->orderBy('start_datetime')
            ->limit(self::EVENT_LIMIT)
            ->get();

        $past = Event::query()
            ->published()
            ->where('start_datetime', '<', $now)
            ->with('eventType:id,event_name')
            ->orderByDesc('start_datetime')
            ->limit(self::EVENT_LIMIT - $upcoming->count())
            ->get();

        return $upcoming->concat($past)
            ->map(fn (Event $event): array => [
                'id' => $event->id,
                'title' => $event->title,
                'type' => $event->eventType?->event_name,
                'start_datetime' => $event->start_datetime?->format('Y-m-d H:i'),
                'is_upcoming' => $event->start_datetime?->greaterThanOrEqualTo($now) ?? false,
            ])
            ->values()
            ->all();
    }

    /**
     * Documents that are already expired or expire within the warning window.
     *
     * @return list<array<string, mixed>>
     */
    private function expiringDocuments(Carbon $today): array
    {
        return EmployeeDocument::query()
            ->with(['employee:id,user_id,emp_num', 'employee.user:id,name', 'documentType:id,document_name'])
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<=', $today->copy()->addDays(self::EXPIRY_WARNING_DAYS)->toDateString())
            ->orderBy('expiry_date')
            ->limit(6)
            ->get()
            ->map(fn (EmployeeDocument $document): array => [
                'id' => $document->id,
                'employee_name' => $document->employee?->user?->name ?? "Employee #{$document->employee_id}",
                'document_name' => $document->documentType?->document_name,
                'expiry_date' => $document->expiry_date?->format('Y-m-d'),
                'days_remaining' => (int) $today->diffInDays($document->expiry_date, false),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentLeaveRequests(bool $includeWorkFromHome): array
    {
        return $this->leaveRequests($includeWorkFromHome)
            ->with(['employee:id,user_id,emp_num', 'employee.user:id,name', 'leaveType:id,leave_name'])
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (LeaveRequest $leave): array => [
                'id' => $leave->id,
                'employee_name' => $leave->employee?->user?->name ?? "Employee #{$leave->employee_id}",
                'leave_type' => $leave->leaveType?->leave_name,
                'start_date' => $leave->start_date?->format('Y-m-d'),
                'end_date' => $leave->end_date?->format('Y-m-d'),
                'total_days' => $leave->total_days,
                'status' => $leave->status,
            ])
            ->all();
    }
}
