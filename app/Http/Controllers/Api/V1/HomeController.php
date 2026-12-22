<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AssetAssignment;
use App\Models\Event;
use App\Models\Idea;
use App\Models\LeaveBalance;
use App\Models\SalesCrm\Employee;
use App\Models\Visit;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class HomeController extends Controller
{
    #[OA\Get(
        path: '/api/v1/home',
        summary: 'Get employee home dashboard cards',
        security: [['sanctum' => []]],
        tags: ['Dashboard'],
        responses: [
            new OA\Response(response: 200, description: 'Home dashboard data retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Employee record not found'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::query()
            ->with('user:id,name')
            ->where('user_id', $user->id)
            ->first();

        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $eventColumns = [
            'id',
            'event_type_id',
            'organisation_id',
            'title',
            'description',
            'start_datetime',
            'end_datetime',
            'external_link',
        ];
        $eventRelations = [
            'eventType:id,event_code,event_name,event_source,priority,icon_path',
            'organisation:id,org_name,short_name',
        ];

        $eventsToday = Event::query()
            ->select($eventColumns)
            ->with($eventRelations)
            ->published()
            ->forDashboard()
            ->today()
            ->orderBy('start_datetime')
            ->limit(2)
            ->get();

        $upcomingEvents = Event::query()
            ->select($eventColumns)
            ->with($eventRelations)
            ->published()
            ->forDashboard()
            ->upcoming()
            ->orderBy('start_datetime')
            ->limit(2)
            ->get();

        $leaveSummary = LeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('year', now()->year)
            ->selectRaw(
                'COALESCE(SUM(allocated + carried_forward), 0) as total, COALESCE(SUM(used), 0) as used, COALESCE(SUM(balance), 0) as balance'
            )
            ->first();

        $assets = AssetAssignment::query()
            ->with([
                'asset:id,category_id,referenceno,asset_name,details,condition,status,attachment',
                'asset.category:id,category,shortcode',
            ])
            ->where('assigned_to', $employee->id)
            ->where('status', 'Assigned')
            ->orderByDesc('assigned_date')
            ->get()
            ->map(fn (AssetAssignment $assignment): array => [
                'assignment_id' => $assignment->id,
                'asset_id' => $assignment->asset?->id,
                'asset_name' => $assignment->asset?->asset_name,
                'referenceno' => $assignment->asset?->referenceno,
                'category' => $assignment->asset?->category?->category,
                'category_shortcode' => $assignment->asset?->category?->shortcode,
                'details' => $assignment->asset?->details,
                'condition' => $assignment->asset?->condition,
                'status' => $assignment->asset?->status,
                'attachment_url' => $assignment->asset?->attachment
                    ? asset('storage/'.$assignment->asset->attachment)
                    : null,
                'assigned_date' => $assignment->assigned_date?->format('Y-m-d'),
                'condition_during_assign' => $assignment->note,
                'assigned_to' => [
                    'id' => $employee->id,
                    'name' => $employee->user?->name,
                    'employee_code' => $employee->employee_code ?? $employee->emp_num,
                ],
            ]);

        $ideas = Idea::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(2)
            ->get(['id', 'title', 'status', 'created_at']);

        return $this->successResponse([
            'events_today' => $eventsToday,
            'leave' => [
                'total' => (float) $leaveSummary->total,
                'used' => (float) $leaveSummary->used,
                'balance' => (float) $leaveSummary->balance,
            ],
            'assets' => $assets,
            'upcoming_events' => $upcomingEvents,
            'visits' => [
                'total' => Visit::query()
                    ->where('created_by', $employee->id)
                    ->count(),
            ],
            'ideas' => $ideas,
            'directory' => [
                'employee_count' => Employee::query()
                    ->where('status', 1)
                    ->count(),
            ],
            'unread_notifications_count' => app(NotificationService::class)
                ->unreadCountForUser($user, NotificationService::RECIPIENT_EMPLOYEE),
        ], 'Employee home dashboard fetched successfully.');
    }
}
