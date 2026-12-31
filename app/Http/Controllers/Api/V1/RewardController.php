<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Reward;
use App\Models\RewardApprovalStatus;
use App\Models\RewardCategory;
use App\Models\SalesCrm\Employee;
use App\Services\Notifications\NotificationService;
use App\Services\RewardBulkImportService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use App\Support\SalesCrmRoles;
use App\Support\Xlsx;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

class RewardController extends Controller
{
    /**
     * Get list of active reward categories.
     */
    #[OA\Get(
        path: '/api/v1/rewards/categories',
        summary: 'Get reward categories',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', description: 'Match the reward name or short code.', required: false, schema: new OA\Schema(type: 'string', maxLength: 100)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Reward categories retrieved successfully'),
        ]
    )]
    public function categories(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $categories = RewardCategory::query()
            ->where('status', 1)
            ->when(
                filled($filters['search'] ?? null),
                function (Builder $query) use ($filters): void {
                    $search = trim((string) $filters['search']);
                    $query->where(function (Builder $query) use ($search): void {
                        $query->where('reward_name', 'like', "%{$search}%")
                            ->orWhere('short_code', 'like', "%{$search}%");
                    });
                },
            )
            ->orderBy('reward_name')
            ->get(['id', 'reward_name', 'short_code', 'details']);

        return $this->successResponse($categories, 'Reward categories fetched successfully.');
    }

    #[OA\Get(
        path: '/api/v1/rewards/statuses',
        summary: 'List reward status values, labels, and employee reward counts',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        responses: [
            new OA\Response(response: 200, description: 'Reward statuses fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function statuses(Request $request): JsonResponse
    {
        $user = $request->user();
        $employeeId = $user
            ? Employee::query()->where('user_id', $user->id)->value('id')
            : null;

        $countsByStatus = $employeeId
            ? Reward::query()
                ->where('submitted_by', $employeeId)
                ->selectRaw('status, COUNT(*) AS status_count')
                ->groupBy('status')
                ->pluck('status_count', 'status')
            : collect();

        return $this->successResponse([
            'statuses' => array_map(
                fn (string $status): array => [
                    'value' => $status,
                    'label' => ucfirst($status),
                    'total_count' => (int) ($countsByStatus->get($status) ?? 0),
                ],
                Reward::STATUSES,
            ),
            'payment_statuses' => array_map(
                fn (string $status): array => ['value' => $status, 'label' => strtoupper($status === 'not_applicable' ? 'Not Applicable' : $status)],
                Reward::PAYMENT_STATUSES,
            ),
        ], 'Reward statuses fetched successfully.');
    }

    /**
     * Get employee personal rewards summary for the mobile dashboard.
     * Shows this month's reward amount, this year's total reward amount, and total count.
     */
    #[OA\Get(
        path: '/api/v1/rewards/summary',
        summary: 'Get employee personal rewards summary metrics',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        parameters: [
            new OA\Parameter(name: 'year', in: 'query', description: 'Filter by year (e.g. 2026)', required: false, schema: new OA\Schema(type: 'integer', example: 2026)),
            new OA\Parameter(name: 'month', in: 'query', description: 'Filter by month number 1-12', required: false, schema: new OA\Schema(type: 'integer', example: 11)),
            new OA\Parameter(name: 'category_id', in: 'query', description: 'Filter by category ID', required: false, schema: new OA\Schema(type: 'integer', example: 1)),
            new OA\Parameter(name: 'status', in: 'query', description: 'Filter by status (approved, paid, pending)', required: false, schema: new OA\Schema(type: 'string', example: 'approved')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Rewards summary retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Employee record not found'),
        ]
    )]
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        // Optional Year filter (e.g. ?year=2025), default to current year
        $targetYear = $request->filled('year') ? (int) $request->input('year') : (int) now()->year;
        $yearStart = Carbon::create($targetYear, 1, 1)->startOfYear();
        $yearEnd = (clone $yearStart)->endOfYear();

        // Optional Month filter (e.g. ?month=11 or ?date=2026-11), default to current month
        if ($request->filled('month')) {
            $monthNum = (int) $request->input('month');
            $monthStart = Carbon::create($targetYear, $monthNum, 1)->startOfMonth();
            $monthEnd = (clone $monthStart)->endOfMonth();
        } else {
            $monthStart = now()->startOfMonth();
            $monthEnd = now()->endOfMonth();
        }

        // Base query for rewards awarded/approved/paid to this employee
        $baseQuery = Reward::query()
            ->where('submitted_by', $employee->id);

        // Optional Category filter
        if ($request->filled('category_id') && $request->input('category_id') !== 'all') {
            $baseQuery->where('category_id', (int) $request->input('category_id'));
        }

        // Optional Status filter (default to approved earned rewards, or allow filtering)
        if ($request->filled('status') && $request->input('status') !== 'all') {
            $status = (string) $request->input('status');
            if ($status === 'paid') {
                $baseQuery->where('payment_status', 'paid');
            } elseif ($status === 'approved') {
                $baseQuery->where('status', 'approved')->where('payment_status', '!=', 'paid');
            } elseif (in_array($status, Reward::PAYMENT_STATUSES, true)) {
                $baseQuery->where('payment_status', $status);
            } else {
                $baseQuery->where('status', $status);
            }
        } else {
            $baseQuery->where('status', 'approved');
        }

        // Month metrics (filtered by target month)
        $monthQuery = (clone $baseQuery)->whereBetween('submitted_date', [$monthStart, $monthEnd]);
        $monthAmount = (float) $monthQuery->sum('amount');
        $monthCount = $monthQuery->count();

        // Year metrics (filtered by target year)
        $yearQuery = (clone $baseQuery)->whereBetween('submitted_date', [$yearStart, $yearEnd]);
        $yearAmount = (float) $yearQuery->sum('amount');
        $yearCount = $yearQuery->count();
        $yearPaidQuery = (clone $yearQuery)->where('payment_status', 'paid');
        $yearApprovedQuery = (clone $yearQuery)->where('status', 'approved')->where('payment_status', '!=', 'paid');

        // Lifetime total metrics
        $totalAmount = (float) (clone $baseQuery)->sum('amount');
        $totalCount = (clone $baseQuery)->count();
        $totalPaidQuery = (clone $baseQuery)->where('payment_status', 'paid');
        $totalApprovedQuery = (clone $baseQuery)->where('status', 'approved')->where('payment_status', '!=', 'paid');

        // Pending nominations count for awareness
        $pendingCount = Reward::query()
            ->where('submitted_by', $employee->id)
            ->where('status', 'pending')
            ->count();

        // Monthly breakdown for charts/graphs (for the selected year)
        $monthlyBreakdown = [];
        for ($m = 1; $m <= 12; $m++) {
            $mStart = Carbon::create($targetYear, $m, 1)->startOfMonth();
            $mEnd = (clone $mStart)->endOfMonth();

            $mRewards = (clone $baseQuery)->whereBetween('submitted_date', [$mStart, $mEnd]);
            $monthlyBreakdown[] = [
                'month_number' => $m,
                'month_name' => $mStart->format('M'),
                'amount' => round((float) $mRewards->sum('amount'), 2),
                'count' => $mRewards->count(),
            ];
        }

        // Recent rewards for dashboard list preview
        $recentRewards = (clone $baseQuery)
            ->with(['category:id,reward_name,short_code'])
            ->orderByDesc('submitted_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get([
                'id', 'claim_no', 'category_id', 'amount', 'currency', 'status', 'payment_status',
                'approval_amount', 'total_deduction', 'total_paid', 'remaining_payable', 'submitted_date', 'description',
            ]);

        $currency = Reward::query()->where('submitted_by', $employee->id)->value('currency') ?: 'AED';

        return $this->successResponse([
            'currency' => $currency,
            'joining_date' => $employee->joining_date?->format('Y-m-d'),
            'filters_applied' => [
                'year' => $targetYear,
                'month' => (int) $monthStart->format('n'),
                'category_id' => $request->input('category_id'),
                'status' => $request->input('status'),
            ],
            'selected_month' => [
                'month_number' => (int) $monthStart->format('n'),
                'month_name' => $monthStart->format('F Y'),
                'amount' => round($monthAmount, 2),
                'count' => $monthCount,
            ],
            'selected_year' => [
                'year' => $targetYear,
                'amount' => round($yearAmount, 2),
                'count' => $yearCount,
                'paid_amount' => round((float) (clone $yearPaidQuery)->sum('amount'), 2),
                'paid_count' => (clone $yearPaidQuery)->count(),
                'approved_amount' => round((float) (clone $yearApprovedQuery)->sum('amount'), 2),
                'approved_count' => (clone $yearApprovedQuery)->count(),
            ],
            'total_rewards' => [
                'amount' => round($totalAmount, 2),
                'count' => $totalCount,
                'paid_amount' => round((float) (clone $totalPaidQuery)->sum('amount'), 2),
                'paid_count' => (clone $totalPaidQuery)->count(),
                'approved_amount' => round((float) (clone $totalApprovedQuery)->sum('amount'), 2),
                'approved_count' => (clone $totalApprovedQuery)->count(),
            ],
            'monthly_breakdown' => $monthlyBreakdown,
            'pending_rewards_count' => $pendingCount,
            'recent_rewards' => $recentRewards,
        ], 'Employee reward summary fetched successfully.');
    }

    /**
     * Get list of other employees' achieved rewards (approved/paid only), visible to all employees.
     */
    #[OA\Get(
        path: '/api/v1/rewards/achievers',
        summary: 'List achieved (approved/paid) rewards across all employees',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        parameters: [
            new OA\Parameter(name: 'category_id', in: 'query', description: 'Filter by category ID', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'year', in: 'query', description: 'Filter by submission year (e.g. 2026)', required: false, schema: new OA\Schema(type: 'integer', example: 2026)),
            new OA\Parameter(name: 'month', in: 'query', description: 'Filter by submission month number 1-12', required: false, schema: new OA\Schema(type: 'integer', example: 11)),
            new OA\Parameter(name: 'status', in: 'query', description: 'Filter by achieved status (approved or paid). Defaults to both.', required: false, schema: new OA\Schema(type: 'string', enum: ['approved', 'paid'])),
            new OA\Parameter(name: 'per_page', in: 'query', description: 'Pagination page size (default 15)', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'page', in: 'query', description: 'Page number', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Achievers list retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function achievers(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $query = Reward::with([
            'category:id,reward_name,short_code',
            'employee:id,user_id,emp_num,designation',
            'employee.user:id,name',
        ]);

        // Only ever show achieved rewards, never pending/rejected
        if ($request->filled('status') && in_array($request->input('status'), ['approved', 'paid'], true)) {
            if ($request->input('status') === 'paid') {
                $query->where('status', 'approved')->where('payment_status', 'paid');
            } else {
                $query->where('status', 'approved')->where('payment_status', '!=', 'paid');
            }
        } else {
            $query->where('status', 'approved');
        }

        if ($request->filled('category_id') && $request->input('category_id') !== 'all') {
            $query->where('category_id', (int) $request->input('category_id'));
        }

        if ($request->filled('year')) {
            $query->whereYear('submitted_date', (int) $request->input('year'));
        }

        if ($request->filled('month')) {
            $query->whereMonth('submitted_date', (int) $request->input('month'));
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 15)));
        $achievers = $query->orderByDesc('submitted_date')
            ->orderByDesc('id')
            ->paginate($perPage, [
                'id', 'category_id', 'submitted_by', 'claim_no', 'amount', 'currency', 'status', 'payment_status',
                'approval_amount', 'total_deduction', 'total_paid', 'remaining_payable', 'submitted_date', 'description',
            ]);

        return $this->successResponse($achievers, 'Reward achievers fetched successfully.');
    }

    /**
     * Get recognition recipients grouped by reward category shortcode:
     * GOAT & Star of the Quarter for the last quarter, and Industrial Photography for the last month.
     */
    #[OA\Get(
        path: '/api/v1/rewards/recognition',
        summary: 'Get recognition recipients by category (GOAT & Star of Quarter: last quarter, Industrial Photography: last month)',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        responses: [
            new OA\Response(response: 200, description: 'Up to three unique qualifying recipients per category (GOAT and STAR-OF-QUARTER for last quarter; INDUSTRIAL-PHOTOGRAPHY for last month), newest first, with their latest qualifying submitted_date (YYYY-MM-DD)'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function recognition(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $shortCodes = [
            'GOAT',
            'STAR-OF-QUARTER',
            'INDUSTRIAL-PHOTOGRAPHY',
        ];

        $categories = RewardCategory::query()
            ->active()
            ->whereIn('short_code', $shortCodes)
            ->get(['id', 'reward_name', 'short_code'])
            ->keyBy('short_code');

        $lastQuarterStart = now()->subQuarterNoOverflow()->startOfQuarter();
        $lastQuarterEnd = $lastQuarterStart->copy()->endOfQuarter();
        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth();
        $lastMonthEnd = $lastMonthStart->copy()->endOfMonth();

        $lastQuarterCategoryIds = collect(['GOAT', 'STAR-OF-QUARTER'])
            ->map(fn (string $code): ?int => $categories->get($code)?->id)
            ->filter()
            ->values()
            ->all();

        $lastMonthCategoryIds = collect(['INDUSTRIAL-PHOTOGRAPHY'])
            ->map(fn (string $code): ?int => $categories->get($code)?->id)
            ->filter()
            ->values()
            ->all();

        $lastQuarterRewards = $this->recognitionRewardsByCategory(
            $lastQuarterCategoryIds,
            fn (Builder $query) => $query->whereBetween('submitted_date', [$lastQuarterStart, $lastQuarterEnd]),
        );

        $lastMonthRewards = $this->recognitionRewardsByCategory(
            $lastMonthCategoryIds,
            fn (Builder $query) => $query->whereBetween('submitted_date', [$lastMonthStart, $lastMonthEnd]),
        );

        $rewardsByCategoryId = $lastQuarterRewards->union($lastMonthRewards);

        $recognition = [];

        foreach ($shortCodes as $shortCode) {
            $category = $categories->get($shortCode);

            if (! $category) {
                $recognition[$shortCode] = [
                    'id' => null,
                    'name' => null,
                    'employees' => null,
                ];

                continue;
            }

            $employees = $this->formatRecognitionEmployees(
                $rewardsByCategoryId->get($category->id, collect()),
            );

            $recognition[$shortCode] = [
                'id' => $category->id,
                'name' => $category->reward_name,
                'employees' => $employees === [] ? null : $employees,
            ];
        }

        return $this->successResponse($recognition, 'Recognition recipients fetched successfully.');
    }

    /**
     * Fetch qualifying recognition rewards grouped by category ID.
     *
     * @param  list<int>  $categoryIds
     * @param  callable(Builder): void  $applyDateFilter
     * @return Collection<int, Collection<int, Reward>>
     */
    private function recognitionRewardsByCategory(array $categoryIds, callable $applyDateFilter): Collection
    {
        if ($categoryIds === []) {
            return collect();
        }

        $query = Reward::query()
            ->whereIn('category_id', $categoryIds)
            ->where('status', 'approved');

        $applyDateFilter($query);

        return $query
            ->with(['employee:id,user_id,image_url', 'employee.user:id,name'])
            ->orderByDesc('submitted_date')
            ->orderByDesc('id')
            ->get(['id', 'category_id', 'submitted_by', 'submitted_date'])
            ->groupBy('category_id');
    }

    /**
     * Format up to three unique recognition recipients from ordered rewards.
     *
     * @param  Collection<int, Reward>  $rewards
     * @return list<array{id: int, name: ?string, image: ?string, submitted_date: string}>
     */
    private function formatRecognitionEmployees(Collection $rewards): array
    {
        return $rewards
            ->map(function (Reward $reward): ?array {
                $employee = $reward->employee;

                return $employee ? [
                    'id' => $employee->id,
                    'name' => $employee->user?->name,
                    'image' => $employee->photoUrl(),
                    'submitted_date' => $reward->submitted_date->toDateString(),
                ] : null;
            })
            ->filter()
            ->unique('id')
            ->take(3)
            ->values()
            ->all();
    }

    /**
     * Get list of rewards for the authenticated employee (Self-Service).
     */
    #[OA\Get(
        path: '/api/v1/rewards',
        summary: 'List personal rewards for the authenticated employee',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', description: 'Filter by status (pending, approved, paid, rejected)', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'category_id', in: 'query', description: 'Filter by category ID', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'day', in: 'query', description: 'Filter by submission day of month (1-31).', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 31)),
            new OA\Parameter(name: 'year', in: 'query', description: 'Filter by submission year (e.g. 2026)', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'month', in: 'query', description: 'Filter by submission month number (1-12)', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'date_filter', in: 'query', description: 'Quick keyword: today, this_month, last_month', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'search', in: 'query', description: 'Search in claim_no, category, or description', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', description: 'Pagination page size (default 15)', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'page', in: 'query', description: 'Page number', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Rewards list retrieved successfully'),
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

        $employee = Employee::where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $dateFilters = $request->validate([
            'day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'year' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);

        $query = Reward::with([
            'category:id,reward_name,short_code',
            'employee:id,user_id,emp_num,designation',
            'employee.user:id,name',
            'approvalStatuses' => function ($q) {
                $q->orderBy('created_at', 'desc');
            },
            'approvalStatuses.doneByUser:id,name',
        ])
            ->where('submitted_by', $employee->id);

        // Filter by Status (e.g. ?status=approved, paid, pending)
        if ($request->filled('status') && $request->input('status') !== 'all') {
            $status = (string) $request->input('status');
            if ($status === 'paid') {
                $query->where('payment_status', 'paid');
            } elseif ($status === 'approved') {
                $query->where('status', 'approved')->where('payment_status', '!=', 'paid');
            } elseif (in_array($status, Reward::PAYMENT_STATUSES, true)) {
                $query->where('payment_status', $status);
            } else {
                $query->where('status', $status);
            }
        }

        if ($request->filled('payment_status') && $request->input('payment_status') !== 'all') {
            $query->where('payment_status', $request->input('payment_status'));
        }

        // Filter by Category (e.g. ?category_id=2)
        if ($request->filled('category_id') && $request->input('category_id') !== 'all') {
            $query->where('category_id', (int) $request->input('category_id'));
        }

        // Filter by Year (e.g. ?year=2026)
        if (isset($dateFilters['year'])) {
            $query->whereYear('submitted_date', (int) $dateFilters['year']);
        }

        // Filter by Month (e.g. ?month=11)
        if (isset($dateFilters['month'])) {
            $query->whereMonth('submitted_date', (int) $dateFilters['month']);
        }

        if (isset($dateFilters['day'])) {
            $query->whereDay('submitted_date', (int) $dateFilters['day']);
        }

        // Filter by Date keyword (today, this_month, last_month)
        if ($request->filled('date_filter') && $request->input('date_filter') !== 'all') {
            $dateFilter = strtolower(trim((string) $request->input('date_filter')));
            if ($dateFilter === 'today') {
                $query->whereDate('submitted_date', now()->toDateString());
            } elseif ($dateFilter === 'this_month') {
                $query->whereBetween('submitted_date', [now()->startOfMonth(), now()->endOfMonth()]);
            } elseif ($dateFilter === 'last_month') {
                $query->whereBetween('submitted_date', [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()]);
            }
        }

        // Search in claim number or description
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function (Builder $q) use ($search): void {
                $q->where('claim_no', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('category', function (Builder $catQ) use ($search): void {
                        $catQ->where('reward_name', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 15)));
        $statusTotals = $this->statusTotals(clone $query);
        $rewards = $query->orderByDesc('id')
            ->paginate($perPage)
            ->through(fn (Reward $reward): Reward => $this->renameStatusDates($reward));

        return $this->successResponse(
            array_merge($rewards->toArray(), $statusTotals),
            'Rewards fetched successfully.',
        );
    }

    /**
     * Get list of all rewards across employees (HR / Finance Access).
     */
    #[OA\Get(
        path: '/api/v1/hr/rewards',
        summary: 'List all rewards across employees (HR & Finance)',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        parameters: [
            new OA\Parameter(name: 'employee_id', in: 'query', description: 'Filter by specific employee ID', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', description: 'Filter by status (pending, approved, paid, rejected)', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'category_id', in: 'query', description: 'Filter by category ID', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'day', in: 'query', description: 'Filter by submission day of month (1-31).', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 31)),
            new OA\Parameter(name: 'year', in: 'query', description: 'Filter by submission year (e.g. 2026)', required: false, schema: new OA\Schema(type: 'integer', example: 2026)),
            new OA\Parameter(name: 'month', in: 'query', description: 'Filter by submission month number 1-12', required: false, schema: new OA\Schema(type: 'integer', example: 11)),
            new OA\Parameter(name: 'date_filter', in: 'query', description: 'Quick keyword: today, this_month, last_month', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'search', in: 'query', description: 'Search across claim_no, employee name, category or description', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', description: 'Pagination page size (default 15)', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'page', in: 'query', description: 'Page number', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'HR rewards list retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR/Finance/Admin required)'),
        ]
    )]
    public function hrIndex(Request $request): JsonResponse
    {
        $dateFilters = $request->validate([
            'day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'year' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);

        $query = Reward::with([
            'category:id,reward_name,short_code',
            'employee:id,user_id,emp_num,designation',
            'employee.user:id,name,email',
            'approvalStatuses' => function ($q) {
                $q->orderBy('created_at', 'desc');
            },
            'approvalStatuses.doneByUser:id,name',
        ]);

        if ($request->filled('employee_id')) {
            $query->where('submitted_by', (int) $request->input('employee_id'));
        }

        if ($request->filled('category_id') && $request->input('category_id') !== 'all') {
            $query->where('category_id', (int) $request->input('category_id'));
        }

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $status = (string) $request->input('status');
            if ($status === 'paid') {
                $query->where('payment_status', 'paid');
            } elseif ($status === 'approved') {
                $query->where('status', 'approved')->where('payment_status', '!=', 'paid');
            } elseif (in_array($status, Reward::PAYMENT_STATUSES, true)) {
                $query->where('payment_status', $status);
            } else {
                $query->where('status', $status);
            }
        }

        if ($request->filled('payment_status') && $request->input('payment_status') !== 'all') {
            $query->where('payment_status', $request->input('payment_status'));
        }

        // Filter by Year (e.g. ?year=2026)
        if (isset($dateFilters['year'])) {
            $query->whereYear('submitted_date', (int) $dateFilters['year']);
        }

        // Filter by Month (e.g. ?month=11)
        if (isset($dateFilters['month'])) {
            $query->whereMonth('submitted_date', (int) $dateFilters['month']);
        }

        if (isset($dateFilters['day'])) {
            $query->whereDay('submitted_date', (int) $dateFilters['day']);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $employeeIds = Employee::query()
                ->whereHas('user', function (Builder $userQ) use ($search): void {
                    $userQ->where('name', 'like', "%{$search}%");
                })
                ->pluck('id');

            $query->where(function (Builder $q) use ($search, $employeeIds): void {
                $q->where('claim_no', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereIn('submitted_by', $employeeIds)
                    ->orWhereHas('category', function (Builder $catQ) use ($search): void {
                        $catQ->where('reward_name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('date_filter') && $request->input('date_filter') !== 'all') {
            $dateFilter = strtolower(trim((string) $request->input('date_filter')));
            if ($dateFilter === 'today') {
                $query->whereDate('submitted_date', now()->toDateString());
            } elseif ($dateFilter === 'this_month') {
                $query->whereBetween('submitted_date', [now()->startOfMonth(), now()->endOfMonth()]);
            } elseif ($dateFilter === 'last_month') {
                $query->whereBetween('submitted_date', [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()]);
            } else {
                try {
                    $exact = Carbon::parse($dateFilter)->toDateString();
                    $query->whereDate('submitted_date', $exact);
                } catch (\Throwable) {
                }
            }
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 15)));
        $statusTotals = $this->statusTotals(clone $query);
        $rewards = $query->orderByDesc('id')
            ->paginate($perPage)
            ->through(fn (Reward $reward): Reward => $this->renameStatusDates($reward));

        return $this->successResponse(
            array_merge($rewards->toArray(), $statusTotals),
            'HR rewards list retrieved successfully.',
        );
    }

    /**
     * Apply / Nominate for a reward (Self-Service or HR delegation).
     */
    #[OA\Post(
        path: '/api/v1/rewards',
        summary: 'Submit / nominate a reward claim',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['category_id', 'amount', 'description'],
                    properties: [
                        new OA\Property(property: 'category_id', type: 'integer', example: 1),
                        new OA\Property(property: 'amount', type: 'number', format: 'float', example: 500.00),
                        new OA\Property(property: 'currency', type: 'string', example: 'AED'),
                        new OA\Property(property: 'description', type: 'string', example: 'Completed critical project deployment'),
                        new OA\Property(property: 'employee_id', type: 'integer', description: 'Optional for HR users to submit on behalf of an employee', example: 4),
                        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'approved', 'paid'], example: 'pending'),
                        new OA\Property(property: 'submitted_date', type: 'string', format: 'date', example: '2026-11-14'),
                        new OA\Property(property: 'comments', type: 'string', example: 'Approved nomination by supervisor'),
                        new OA\Property(property: 'document', type: 'string', format: 'binary', description: 'Supporting document (PDF, PNG, JPG up to 10MB)'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Reward claim submitted successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        try {
            $validated = $request->validate([
                'employee_id' => ['nullable', 'exists:salescrm.employees,id'],
                'submitted_by' => ['nullable', 'exists:salescrm.employees,id'],
                'category_id' => ['required', 'exists:reward_categories,id'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'currency' => ['nullable', 'string', 'max:10'],
                'description' => ['required', 'string'],
                'status' => ['nullable', Rule::in(['pending', 'approved', 'paid'])],
                'submitted_date' => ['nullable', 'date'],
                'comments' => ['nullable', 'string', 'max:1000'],
                'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            ]);
        } catch (ValidationException $e) {
            return $this->errorResponse('Validation failed.', 422, $e->errors());
        }

        $isHrOrAdmin = SalesCrmRoles::userHasAnyRole((int) $user->id, ['admin', 'hr', 'finance']);
        $targetEmployeeId = ($isHrOrAdmin && (! empty($validated['employee_id']) || ! empty($validated['submitted_by'])))
            ? ($validated['employee_id'] ?? $validated['submitted_by'])
            : Employee::where('user_id', $user->id)->value('id');

        if (! $targetEmployeeId) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $requestedStatus = ($isHrOrAdmin && ! empty($validated['status']))
            ? $validated['status']
            : 'pending';

        $submittedDate = ($isHrOrAdmin && ! empty($validated['submitted_date']))
            ? Carbon::parse($validated['submitted_date'])
            : now();

        $year = $submittedDate->format('Y');
        $prefix = "REW-{$year}-";
        $lastClaim = Reward::withTrashed()->where('claim_no', 'like', "{$prefix}%")->orderByDesc('id')->value('claim_no');
        $nextSeq = 1;
        if ($lastClaim && preg_match('/REW-\d{4}-(\d+)/', $lastClaim, $matches)) {
            $nextSeq = (int) $matches[1] + 1;
        }
        $claimNo = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        $documentPath = null;
        if ($request->hasFile('document')) {
            $documentPath = $request->file('document')->store('rewards', 'public');
        }

        $currency = $validated['currency'] ?? 'AED';
        $amount = round((float) $validated['amount'], 2);
        $dbStatus = $requestedStatus === 'paid' ? 'approved' : $requestedStatus;
        $paymentStatus = match ($requestedStatus) {
            'paid' => 'paid',
            'approved' => 'OTP',
            default => 'not_applicable',
        };
        $approvalAmount = in_array($requestedStatus, ['approved', 'paid'], true) ? $amount : 0.0;
        $totalPaid = $requestedStatus === 'paid' ? $amount : 0.0;
        $remainingPayable = $requestedStatus === 'approved' ? $amount : 0.0;

        $reward = Reward::create([
            'claim_no' => $claimNo,
            'category_id' => $validated['category_id'],
            'submitted_by' => $targetEmployeeId,
            'amount' => $amount,
            'currency' => $currency,
            'approval_amount' => $approvalAmount,
            'total_deduction' => 0.0,
            'total_paid' => $totalPaid,
            'remaining_payable' => $remainingPayable,
            'document_file' => $documentPath,
            'status' => $dbStatus,
            'payment_status' => $paymentStatus,
            'submitted_date' => $submittedDate,
        ]);

        $defaultComment = match ($requestedStatus) {
            'paid' => 'Existing reward recorded as paid.',
            'approved' => 'Existing reward recorded as approved.',
            default => 'Claim submitted via Mobile App.',
        };

        $reward->approvalStatuses()->create([
            'done_by' => $user->id,
            'done_on' => $submittedDate,
            'comments' => ! empty($validated['comments']) ? $validated['comments'] : $defaultComment,
            'status' => $dbStatus,
            'payment_status' => $paymentStatus,
            'amount' => $amount,
            'currency' => $currency,
        ]);

        $notifications = app(NotificationService::class);
        if ($requestedStatus === 'pending') {
            $employee = Employee::query()->with('user:id,name')->find($targetEmployeeId);
            $employeeName = $employee?->user?->name ?? $employee?->emp_num ?? 'An employee';
            $notifications->notifyRoles(
                roles: ['hr', 'admin', 'finance'],
                event: NotificationType::RewardSubmitted,
                module: NotificationModule::Reward,
                title: 'New Reward Claim',
                body: "{$employeeName} submitted reward claim {$claimNo} ({$reward->currency} {$reward->amount}).",
                entityId: (int) $reward->id,
                route: '/rewards',
                excludeUserId: (int) $user->id,
                actorName: $employeeName,
                employeeId: (int) $targetEmployeeId,
            );
        } elseif (in_array($requestedStatus, ['approved', 'paid'], true)) {
            $notifications->notifyEmployee(
                employee: (int) $targetEmployeeId,
                event: $requestedStatus === 'paid' ? NotificationType::RewardPaid : NotificationType::RewardApproved,
                module: NotificationModule::Reward,
                title: 'Reward '.ucfirst($requestedStatus),
                body: "Your reward claim {$claimNo} ({$reward->currency} {$reward->amount}) was recorded as {$requestedStatus}.",
                entityId: (int) $reward->id,
                route: '/rewards',
            );
        }

        return $this->successResponse($this->renameStatusDates($reward->load('category')), 'Reward claim submitted successfully.', 201);
    }

    /**
     * Add existing or new reward for an employee (HR / Finance Access).
     */
    #[OA\Post(
        path: '/api/v1/hr/rewards',
        summary: 'Add / record a reward for any employee (HR & Finance)',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['category_id', 'amount', 'description'],
                    properties: [
                        new OA\Property(property: 'employee_id', type: 'integer', description: 'Employee receiving the reward', example: 4),
                        new OA\Property(property: 'category_id', type: 'integer', example: 1),
                        new OA\Property(property: 'amount', type: 'number', format: 'float', example: 1000.00),
                        new OA\Property(property: 'currency', type: 'string', example: 'AED'),
                        new OA\Property(property: 'description', type: 'string', example: 'Annual outstanding achievement award'),
                        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'approved', 'paid'], example: 'approved'),
                        new OA\Property(property: 'award_date', type: 'string', format: 'date', example: '2026-11-01'),
                        new OA\Property(property: 'comments', type: 'string', example: 'Awarded by Executive Director'),
                        new OA\Property(property: 'document', type: 'string', format: 'binary', description: 'Supporting certificate or voucher file'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Reward recorded successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
            new OA\Response(response: 403, description: 'Forbidden (HR/Finance required)'),
        ]
    )]
    public function hrStore(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        try {
            $validated = $request->validate([
                'employee_id' => ['nullable', 'exists:salescrm.employees,id'],
                'submitted_by' => ['nullable', 'exists:salescrm.employees,id'],
                'category_id' => ['required', 'exists:reward_categories,id'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'currency' => ['nullable', 'string', 'max:10'],
                'description' => ['required', 'string'],
                'status' => ['nullable', Rule::in(['pending', 'approved', 'paid'])],
                'submitted_date' => ['nullable', 'date'],
                'award_date' => ['nullable', 'date'],
                'comments' => ['nullable', 'string', 'max:1000'],
                'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            ]);
        } catch (ValidationException $e) {
            return $this->errorResponse('Validation failed.', 422, $e->errors());
        }

        $employeeId = $validated['employee_id'] ?? $validated['submitted_by'] ?? null;
        if (! $employeeId) {
            $employeeId = Employee::where('user_id', $user->id)->value('id');
        }

        if (! $employeeId) {
            return $this->errorResponse('Employee ID is required.', 422, [
                'employee_id' => ['Please specify an employee to award.'],
            ]);
        }

        $requestedStatus = $validated['status'] ?? 'approved';
        $submittedDate = ! empty($validated['submitted_date'])
            ? Carbon::parse($validated['submitted_date'])
            : (! empty($validated['award_date']) ? Carbon::parse($validated['award_date']) : now());

        $year = $submittedDate->format('Y');
        $prefix = "REW-{$year}-";
        $lastClaim = Reward::withTrashed()->where('claim_no', 'like', "{$prefix}%")->orderByDesc('id')->value('claim_no');
        $nextSeq = 1;
        if ($lastClaim && preg_match('/REW-\d{4}-(\d+)/', $lastClaim, $matches)) {
            $nextSeq = (int) $matches[1] + 1;
        }
        $claimNo = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        $documentPath = null;
        if ($request->hasFile('document')) {
            $documentPath = $request->file('document')->store('rewards', 'public');
        }

        $currency = $validated['currency'] ?? 'AED';
        $amount = round((float) $validated['amount'], 2);
        $dbStatus = $requestedStatus === 'paid' ? 'approved' : $requestedStatus;
        $paymentStatus = match ($requestedStatus) {
            'paid' => 'paid',
            'approved' => 'OTP',
            default => 'not_applicable',
        };
        $approvalAmount = in_array($requestedStatus, ['approved', 'paid'], true) ? $amount : 0.0;
        $totalPaid = $requestedStatus === 'paid' ? $amount : 0.0;
        $remainingPayable = $requestedStatus === 'approved' ? $amount : 0.0;

        $reward = Reward::create([
            'claim_no' => $claimNo,
            'category_id' => $validated['category_id'],
            'submitted_by' => $employeeId,
            'amount' => $amount,
            'currency' => $currency,
            'approval_amount' => $approvalAmount,
            'total_deduction' => 0.0,
            'total_paid' => $totalPaid,
            'remaining_payable' => $remainingPayable,
            'description' => $validated['description'],
            'document_file' => $documentPath,
            'status' => $dbStatus,
            'payment_status' => $paymentStatus,
            'submitted_date' => $submittedDate,
        ]);

        $defaultComment = match ($requestedStatus) {
            'paid' => 'Existing reward recorded as paid via HR access.',
            'approved' => 'Existing reward recorded as approved via HR access.',
            default => 'Reward claim submitted via HR access.',
        };

        $reward->approvalStatuses()->create([
            'done_by' => $user->id,
            'done_on' => $submittedDate,
            'comments' => ! empty($validated['comments']) ? $validated['comments'] : $defaultComment,
            'status' => $dbStatus,
            'payment_status' => $paymentStatus,
            'amount' => $amount,
            'currency' => $currency,
        ]);

        $notifications = app(NotificationService::class);
        if ($requestedStatus === 'pending') {
            $employee = Employee::query()->with('user:id,name')->find($employeeId);
            $employeeName = $employee?->user?->name ?? $employee?->emp_num ?? 'An employee';
            $notifications->notifyRoles(
                roles: ['hr', 'admin', 'finance'],
                event: NotificationType::RewardSubmitted,
                module: NotificationModule::Reward,
                title: 'New Reward Claim',
                body: "{$employeeName} submitted reward claim {$claimNo} ({$reward->currency} {$reward->amount}).",
                entityId: (int) $reward->id,
                route: '/rewards',
                excludeUserId: (int) $user->id,
                actorName: $employeeName,
                employeeId: (int) $employeeId,
            );
        } elseif (in_array($requestedStatus, ['approved', 'paid'], true)) {
            $notifications->notifyEmployee(
                employee: (int) $employeeId,
                event: $requestedStatus === 'paid' ? NotificationType::RewardPaid : NotificationType::RewardApproved,
                module: NotificationModule::Reward,
                title: 'Reward '.ucfirst($requestedStatus),
                body: "Your reward claim {$claimNo} ({$reward->currency} {$reward->amount}) was recorded as {$requestedStatus}.",
                entityId: (int) $reward->id,
                route: '/rewards',
            );
        }

        return $this->successResponse(
            $this->renameStatusDates($reward->load(['category', 'employee.user', 'approvalStatuses.doneByUser'])),
            'Reward added successfully for employee.',
            201
        );
    }

    /**
     * Get specific reward details (Self-Service).
     */
    #[OA\Get(
        path: '/api/v1/rewards/{id}',
        summary: 'Get details of an employee reward claim',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Reward ID', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Reward details fetched successfully'),
            new OA\Response(response: 404, description: 'Reward claim not found'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function show(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $reward = Reward::with([
            'category:id,reward_name,short_code',
            'employee:id,user_id,emp_num,designation',
            'employee.user:id,name',
            'approvalStatuses' => function ($q) {
                $q->orderBy('created_at', 'desc');
            },
            'approvalStatuses.doneByUser:id,name',
        ])
            ->where('id', $id)
            ->where('submitted_by', $employee->id)
            ->first();

        if (! $reward) {
            return $this->errorResponse('Reward claim not found.', 404);
        }

        return $this->successResponse($this->renameStatusDates($reward), 'Reward details fetched successfully.');
    }

    /**
     * Get specific reward details (HR / Finance Access).
     */
    #[OA\Get(
        path: '/api/v1/hr/rewards/{id}',
        summary: 'Get details of any employee reward (HR & Finance)',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Reward ID', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Reward details fetched successfully'),
            new OA\Response(response: 404, description: 'Reward record not found'),
            new OA\Response(response: 403, description: 'Forbidden (HR/Finance required)'),
        ]
    )]
    public function hrShow(Request $request, $id): JsonResponse
    {
        $reward = Reward::with([
            'category:id,reward_name,short_code',
            'employee:id,user_id,emp_num,designation',
            'employee.user:id,name,email',
            'approvalStatuses' => function ($q) {
                $q->orderBy('created_at', 'desc');
            },
            'approvalStatuses.doneByUser:id,name',
        ])
            ->where('id', $id)
            ->first();

        if (! $reward) {
            return $this->errorResponse('Reward record not found.', 404);
        }

        return $this->successResponse($this->renameStatusDates($reward), 'Reward details fetched successfully.');
    }

    /**
     * Update claim approval status via HR API (Approve, Mark as Paid, Reject).
     */
    #[OA\Post(
        path: '/api/v1/hr/rewards/{id}/status',
        summary: 'Update reward claim status (Approve, Pay, Reject)',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Reward ID', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['status'],
                properties: [
                    new OA\Property(property: 'status', type: 'string', enum: ['approved', 'paid', 'rejected', 'cancelled'], example: 'approved'),
                    new OA\Property(property: 'approval_amount', type: 'number', format: 'float', description: 'Optional approved amount when approving (defaults to claim amount)', example: 800.00),
                    new OA\Property(property: 'paid_amount', type: 'number', format: 'float', description: 'Optional payment amount when marking as paid (defaults to remaining payable)', example: 500.00),
                    new OA\Property(property: 'comments', type: 'string', description: 'Mandatory when rejecting', example: 'Approved by HR manager'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Status updated successfully'),
            new OA\Response(response: 422, description: 'Validation failed or missing rejection comments'),
            new OA\Response(response: 403, description: 'Only Finance or Admin can mark as paid'),
            new OA\Response(response: 404, description: 'Reward claim not found'),
        ]
    )]
    public function updateHrStatus(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $reward = Reward::find($id);
        if (! $reward) {
            return $this->errorResponse('Reward claim not found.', 404);
        }

        try {
            $validated = $request->validate([
                'status' => ['required', Rule::in(['approved', 'paid', 'rejected', 'cancelled'])],
                'approval_amount' => ['nullable', 'numeric', 'min:0.01'],
                'paid_amount' => ['nullable', 'numeric', 'min:0.01'],
                'comments' => ['nullable', 'string', 'max:1000'],
            ]);
        } catch (ValidationException $e) {
            return $this->errorResponse('Validation failed.', 422, $e->errors());
        }

        $action = $validated['status'];
        $comments = $validated['comments'] ?? null;

        if ($action === 'paid' && ! SalesCrmRoles::userHasAnyRole((int) $user->id, ['finance', 'admin'])) {
            return $this->errorResponse('Only Finance or Admin users can mark claims as paid.', 403);
        }

        if ($action === 'rejected' && empty($comments)) {
            return $this->errorResponse('Please provide a reason for rejecting this claim.', 422, [
                'comments' => ['Please provide a reason for rejecting this claim.'],
            ]);
        }

        $currency = $reward->currency ?: 'AED';
        $historyAmount = (float) $reward->amount;

        if ($action === 'approved') {
            $approvedAmount = isset($validated['approval_amount'])
                ? round((float) $validated['approval_amount'], 2)
                : (float) $reward->amount;

            if ($approvedAmount > (float) $reward->amount) {
                return $this->errorResponse('Validation failed.', 422, [
                    'approval_amount' => ['Approval amount cannot exceed the claim amount.'],
                ]);
            }

            $remainingPayable = max(0.0, round($approvedAmount - (float) $reward->total_deduction - (float) $reward->total_paid, 2));
            $paymentStatus = $remainingPayable <= 0
                ? 'paid'
                : ((float) $reward->total_deduction > 0 ? 'OTPAD' : 'OTP');

            $reward->update([
                'status' => 'approved',
                'payment_status' => $paymentStatus,
                'approval_amount' => $approvedAmount,
                'remaining_payable' => $remainingPayable,
            ]);

            $historyAmount = $approvedAmount;
            $dbStatus = 'approved';
            $dbPaymentStatus = $paymentStatus;
        } elseif ($action === 'paid') {
            $effectiveApproval = (float) $reward->approval_amount > 0
                ? (float) $reward->approval_amount
                : (float) $reward->amount;
            $currentPayable = (float) $reward->remaining_payable > 0
                ? (float) $reward->remaining_payable
                : max(0.0, round($effectiveApproval - (float) $reward->total_deduction - (float) $reward->total_paid, 2));

            $paidAmount = isset($validated['paid_amount'])
                ? round((float) $validated['paid_amount'], 2)
                : $currentPayable;

            if ($paidAmount <= 0 || $paidAmount > $currentPayable) {
                return $this->errorResponse('Validation failed.', 422, [
                    'paid_amount' => ['Paid amount must be greater than 0 and cannot exceed remaining payable.'],
                ]);
            }

            $newTotalPaid = round((float) $reward->total_paid + $paidAmount, 2);
            $newRemaining = max(0.0, round($effectiveApproval - (float) $reward->total_deduction - $newTotalPaid, 2));
            $paymentStatus = $newRemaining <= 0
                ? 'paid'
                : ((float) $reward->total_deduction > 0 ? 'OTPAD' : 'OTP');

            $reward->update([
                'status' => 'approved',
                'payment_status' => $paymentStatus,
                'approval_amount' => $effectiveApproval,
                'total_paid' => $newTotalPaid,
                'remaining_payable' => $newRemaining,
            ]);

            $historyAmount = $paidAmount;
            $dbStatus = 'approved';
            $dbPaymentStatus = $paymentStatus;
        } else {
            $reward->update([
                'status' => $action,
                'payment_status' => 'not_applicable',
                'remaining_payable' => 0,
            ]);

            $historyAmount = 0.0;
            $dbStatus = $action;
            $dbPaymentStatus = 'not_applicable';
        }

        $reward->approvalStatuses()->create([
            'done_by' => $user->id,
            'done_on' => now(),
            'comments' => $comments ?: ucfirst($action).' by HR/Finance via Mobile App.',
            'status' => $dbStatus,
            'payment_status' => $dbPaymentStatus,
            'amount' => $historyAmount,
            'currency' => $currency,
        ]);

        if ($reward->submitted_by) {
            $body = match ($action) {
                'paid' => "Your reward claim {$reward->claim_no} ({$currency} ".number_format($historyAmount, 2).") payment was recorded (Payment status: {$dbPaymentStatus}).",
                'rejected' => "Your reward claim {$reward->claim_no} was rejected. Reason: {$comments}",
                'cancelled' => "Your reward claim {$reward->claim_no} was cancelled.",
                default => "Your reward claim {$reward->claim_no} ({$currency} ".number_format($historyAmount, 2).') was approved.',
            };

            app(NotificationService::class)->notifyEmployee(
                employee: (int) $reward->submitted_by,
                event: match ($action) {
                    'paid' => NotificationType::RewardPaid,
                    'rejected', 'cancelled' => NotificationType::RewardRejected,
                    default => NotificationType::RewardApproved,
                },
                module: NotificationModule::Reward,
                title: 'Reward '.ucfirst($action),
                body: $body,
                entityId: (int) $reward->id,
                route: '/rewards',
            );
        }

        return $this->successResponse(
            $this->renameStatusDates($reward->load(['category', 'employee.user', 'approvalStatuses.doneByUser'])),
            "Reward claim updated to {$action} successfully."
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function renameStatusDates(Reward $reward): Reward
    {
        if ($reward->relationLoaded('approvalStatuses')) {
            $reward->setRelation(
                'approvalStatuses',
                $reward->approvalStatuses->map(function (RewardApprovalStatus $status): array {
                    $statusPayload = $status->toArray();
                    $statusPayload['date'] = $statusPayload['done_on'];
                    unset($statusPayload['done_on']);

                    return $statusPayload;
                }),
            );
        }

        return $reward;
    }

    /**
     * @return array<string, float|int>
     */
    private function statusTotals(Builder $query): array
    {
        $rows = $query
            ->reorder()
            ->setEagerLoads([])
            ->selectRaw('
                status,
                payment_status,
                COUNT(*) AS status_count,
                COALESCE(SUM(amount), 0) AS status_amount,
                COALESCE(SUM(CASE WHEN approval_amount > 0 THEN approval_amount ELSE amount END), 0) AS approved_sum,
                COALESCE(SUM(CASE WHEN total_paid > 0 THEN total_paid WHEN payment_status = "paid" THEN (CASE WHEN approval_amount > 0 THEN approval_amount ELSE amount END) ELSE 0 END), 0) AS paid_sum,
                COALESCE(SUM(CASE WHEN remaining_payable > 0 THEN remaining_payable WHEN approval_amount > 0 THEN approval_amount ELSE amount END), 0) AS payable_sum,
                COALESCE(SUM(CASE WHEN status = "rejected" THEN amount WHEN status = "approved" AND approval_amount > 0 AND amount > approval_amount THEN (amount - approval_amount) ELSE 0 END), 0) AS rejected_sum
            ')
            ->groupBy('status', 'payment_status')
            ->get();

        $totals = [
            'total_amount_claim' => 0.0,
            'total_count_claim' => 0,
            'total_amount_pending' => 0.0,
            'total_count_pending' => 0,
            'total_amount_approved' => 0.0,
            'total_count_approved' => 0,
            'total_amount_paid' => 0.0,
            'total_count_paid' => 0,
            'total_amount_rejected' => 0.0,
            'total_count_rejected' => 0,
            'total_amount_otp' => 0.0,
            'total_count_otp' => 0,
            'total_amount_otpad' => 0.0,
            'total_count_otpad' => 0,
        ];

        foreach ($rows as $row) {
            $totals['total_amount_claim'] = round($totals['total_amount_claim'] + (float) $row->status_amount, 2);
            $totals['total_count_claim'] += (int) $row->status_count;

            if ($row->status === 'pending') {
                $totals['total_amount_pending'] = round($totals['total_amount_pending'] + (float) $row->status_amount, 2);
                $totals['total_count_pending'] += (int) $row->status_count;
            } elseif ($row->status === 'rejected') {
                $totals['total_amount_rejected'] = round($totals['total_amount_rejected'] + (float) $row->status_amount, 2);
                $totals['total_count_rejected'] += (int) $row->status_count;
            } elseif ($row->status === 'approved') {
                // Total Approval = sum of approval_amount across all approved claims
                $totals['total_amount_approved'] = round($totals['total_amount_approved'] + (float) $row->approved_sum, 2);
                $totals['total_count_approved'] += (int) $row->status_count;

                if ($row->payment_status === 'paid') {
                    // Total Paid = sum where payment_status = 'paid'
                    $totals['total_amount_paid'] = round($totals['total_amount_paid'] + (float) $row->paid_sum, 2);
                    $totals['total_count_paid'] += (int) $row->status_count;
                } else {
                    // OTP = approved but not paid yet
                    $totals['total_amount_otp'] = round($totals['total_amount_otp'] + (float) $row->approved_sum, 2);
                    $totals['total_count_otp'] += (int) $row->status_count;
                }

                if ($row->payment_status === 'OTPAD') {
                    $totals['total_amount_otpad'] = round($totals['total_amount_otpad'] + (float) $row->payable_sum, 2);
                    $totals['total_count_otpad'] += (int) $row->status_count;
                }
            }
        }

        return $totals;
    }

    /**
     * Download sample CSV or Excel template for bulk importing rewards.
     */
    #[OA\Get(
        path: '/api/v1/hr/rewards/template',
        summary: 'Download sample Excel or CSV template for rewards bulk import',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        parameters: [
            new OA\Parameter(name: 'format', in: 'query', description: 'Template format: excel (default) or csv', required: false, schema: new OA\Schema(type: 'string', enum: ['excel', 'csv'], example: 'excel')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'File download stream (.xlsx or .csv)'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR/Finance required)'),
        ]
    )]
    public function downloadTemplate(Request $request, RewardBulkImportService $importService): Response
    {
        $format = strtolower((string) $request->query('format', 'excel'));

        if ($format === 'csv') {
            $csv = $importService->generateTemplateCsv();

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="rewards_bulk_import_template.csv"',
            ]);
        }

        $workbook = $importService->generateTemplateExcel();

        return response($workbook, 200, [
            'Content-Type' => Xlsx::MIME_TYPE,
            'Content-Disposition' => 'attachment; filename="rewards_bulk_import_template.xlsx"',
        ]);
    }

    /**
     * Bulk import employee rewards from CSV file.
     */
    #[OA\Post(
        path: '/api/v1/hr/rewards/bulk-import',
        summary: 'Bulk import employee rewards via CSV upload (HR & Finance)',
        security: [['sanctum' => []]],
        tags: ['Rewards'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['file'],
                    properties: [
                        new OA\Property(property: 'file', type: 'string', format: 'binary', description: 'CSV file containing employee rewards (max 5MB)'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Bulk import processed with counts of success and failure'),
            new OA\Response(response: 422, description: 'CSV format or validation errors'),
            new OA\Response(response: 403, description: 'Forbidden (HR/Finance required)'),
        ]
    )]
    public function bulkImport(Request $request, RewardBulkImportService $importService): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        try {
            $request->validate([
                'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'], // 5MB limit
            ]);
        } catch (ValidationException $e) {
            return $this->errorResponse('Validation failed.', 422, $e->errors());
        }

        try {
            $result = $importService->importCsv($request->file('file'), $user);

            return $this->successResponse($result, "Bulk import completed. Imported: {$result['imported_count']}, Failed: {$result['failed_count']}.");
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->errorResponse('Bulk import failed: '.$e->getMessage(), 500);
        }
    }
}
