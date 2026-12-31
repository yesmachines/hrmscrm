<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BenefitApprovalStatus;
use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\BenefitApprovalService;
use App\Services\BenefitEligibilityService;
use App\Services\BenefitRequestImportService;
use App\Services\BenefitRequestService;
use App\Services\BenefitTypeService;
use App\Support\BenefitRequestStatus;
use App\Support\Xlsx;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HrBenefitController extends Controller
{
    #[OA\Get(
        path: '/api/v1/hr/benefits/organisations',
        summary: 'List organisations for benefit type forms',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        responses: [
            new OA\Response(response: 200, description: 'Organisations fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
        ]
    )]
    public function organisations(): JsonResponse
    {
        return $this->successResponse(
            Organisation::query()
                ->orderBy('org_name')
                ->get(['id', 'org_name'])
                ->map(fn (Organisation $organisation): array => [
                    'id' => $organisation->id,
                    'name' => $organisation->org_name,
                ])
                ->values()
                ->all(),
            'Organisations fetched successfully.',
        );
    }

    #[OA\Get(
        path: '/api/v1/hr/benefits/types',
        summary: 'List benefit types',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', description: 'Match the benefit name or code.', required: false, schema: new OA\Schema(type: 'string', maxLength: 100)),
            new OA\Parameter(name: 'status', in: 'query', description: '1 for active, 0 for inactive.', required: false, schema: new OA\Schema(type: 'integer', enum: [0, 1])),
            new OA\Parameter(name: 'per_page', in: 'query', description: 'Number of benefit types per page (1–100, default 15).', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 15)),
            new OA\Parameter(name: 'page', in: 'query', description: 'Pagination page number.', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Benefit types fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 422, description: 'Invalid query parameters'),
        ]
    )]
    public function types(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:0,1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $benefitTypes = BenefitType::query()
            ->with('organisation:id,org_name')
            ->withCount('requests')
            ->when(
                filled($filters['search'] ?? null),
                function (Builder $query) use ($filters): void {
                    $search = trim((string) $filters['search']);
                    $query->where(function (Builder $query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
                },
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $query->where('status', (int) $filters['status']),
            )
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->through(fn (BenefitType $benefitType): array => $this->typePayload($benefitType));

        return $this->successPaginatedResponse($benefitTypes, 'types', 'Benefit types fetched successfully.');
    }

    #[OA\Get(
        path: '/api/v1/hr/benefits/types/{benefitType}',
        summary: 'Get a benefit type',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'benefitType', in: 'path', description: 'Benefit type ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Benefit type fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Benefit type not found'),
        ]
    )]
    public function showType(BenefitType $benefitType): JsonResponse
    {
        $benefitType->load('organisation:id,org_name')->loadCount('requests');

        return $this->successResponse(
            ['type' => $this->typePayload($benefitType)],
            'Benefit type fetched successfully.',
        );
    }

    #[OA\Post(
        path: '/api/v1/hr/benefits/types',
        summary: 'Create a benefit type',
        description: 'Configure eligibility, allowed relationships, required documents and an optional PDF claim form. allowed_relationships and allowed_documents accept either an array or a comma/newline separated string. Relationships are required for dependent benefits and must be child, wife, father or mother.',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['organisation_id', 'name', 'code', 'applies_to', 'claim_count', 'minimum_service_year', 'marital_status', 'allowed_documents', 'status'],
                    properties: [
                        new OA\Property(property: 'organisation_id', type: 'integer', example: 1),
                        new OA\Property(property: 'name', type: 'string', example: 'Medical Reimbursement'),
                        new OA\Property(property: 'code', type: 'string', example: 'MEDICAL'),
                        new OA\Property(property: 'applies_to', type: 'string', enum: ['employee', 'dependent']),
                        new OA\Property(property: 'claim_count', type: 'integer', minimum: 1, maximum: 255, description: 'Claims allowed per calendar year.', example: 1),
                        new OA\Property(property: 'minimum_service_year', type: 'integer', minimum: 0, example: 0),
                        new OA\Property(property: 'marital_status', type: 'string', enum: ['married', 'unmarried', 'any']),
                        new OA\Property(property: 'allowed_relationships', type: 'array', items: new OA\Items(type: 'string', enum: ['child', 'wife', 'father', 'mother'])),
                        new OA\Property(property: 'allowed_documents', type: 'array', items: new OA\Items(type: 'string'), example: ['approved claim form', 'passport']),
                        new OA\Property(property: 'status', type: 'integer', enum: [0, 1]),
                        new OA\Property(property: 'claim_form', type: 'string', format: 'binary', description: 'Optional PDF claim form up to 10 MB.'),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Benefit type created successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function storeType(Request $request, BenefitTypeService $benefitTypeService): JsonResponse
    {
        $benefitType = $benefitTypeService->createFromRequest($request);

        return $this->successResponse(
            ['type' => $this->typePayload($benefitType->load('organisation:id,org_name'))],
            'Benefit type created successfully.',
            201,
        );
    }

    #[OA\Post(
        path: '/api/v1/hr/benefits/types/{benefitType}',
        summary: 'Update a benefit type',
        description: 'Accepts PUT, PATCH or POST (use POST for multipart uploads). All fields are required, as when creating. Uploading a new claim_form replaces the current one.',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'benefitType', in: 'path', description: 'Benefit type ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['organisation_id', 'name', 'code', 'applies_to', 'claim_count', 'minimum_service_year', 'marital_status', 'allowed_documents', 'status'],
                    properties: [
                        new OA\Property(property: 'organisation_id', type: 'integer', example: 1),
                        new OA\Property(property: 'name', type: 'string', example: 'Medical Reimbursement'),
                        new OA\Property(property: 'code', type: 'string', example: 'MEDICAL'),
                        new OA\Property(property: 'applies_to', type: 'string', enum: ['employee', 'dependent']),
                        new OA\Property(property: 'claim_count', type: 'integer', minimum: 1, maximum: 255, example: 1),
                        new OA\Property(property: 'minimum_service_year', type: 'integer', minimum: 0, example: 0),
                        new OA\Property(property: 'marital_status', type: 'string', enum: ['married', 'unmarried', 'any']),
                        new OA\Property(property: 'allowed_relationships', type: 'array', items: new OA\Items(type: 'string', enum: ['child', 'wife', 'father', 'mother'])),
                        new OA\Property(property: 'allowed_documents', type: 'array', items: new OA\Items(type: 'string'), example: ['approved claim form', 'passport']),
                        new OA\Property(property: 'status', type: 'integer', enum: [0, 1]),
                        new OA\Property(property: 'claim_form', type: 'string', format: 'binary', description: 'Optional PDF claim form up to 10 MB.'),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Benefit type updated successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Benefit type not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function updateType(
        Request $request,
        BenefitType $benefitType,
        BenefitTypeService $benefitTypeService,
    ): JsonResponse {
        $benefitType = $benefitTypeService->updateFromRequest($request, $benefitType);

        return $this->successResponse(
            ['type' => $this->typePayload($benefitType->load('organisation:id,org_name'))],
            'Benefit type updated successfully.',
        );
    }

    #[OA\Post(
        path: '/api/v1/hr/benefits/types/{benefitType}/status',
        summary: 'Activate or deactivate a benefit type',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'benefitType', in: 'path', description: 'Benefit type ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['status'],
                properties: [
                    new OA\Property(property: 'status', type: 'integer', enum: [0, 1], description: '1 to activate, 0 to deactivate.'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Benefit type status updated successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Benefit type not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function updateTypeStatus(Request $request, BenefitType $benefitType): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:0,1']]);
        $benefitType->update(['status' => (int) $validated['status']]);

        return $this->successResponse(
            ['type' => $this->typePayload($benefitType->load('organisation:id,org_name'))],
            'Benefit type status updated successfully.',
        );
    }

    #[OA\Get(
        path: '/api/v1/hr/benefits/types/{benefitType}/claim-form',
        summary: 'Download a benefit type’s claim form',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'benefitType', in: 'path', description: 'Benefit type ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Claim form downloaded successfully',
                content: new OA\MediaType(mediaType: 'application/octet-stream', schema: new OA\Schema(type: 'string', format: 'binary')),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Claim form not found'),
        ]
    )]
    public function downloadClaimForm(BenefitType $benefitType): StreamedResponse|JsonResponse
    {
        $path = $benefitType->claim_form_file;

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            return $this->errorResponse('Claim form not found.', 404);
        }

        return Storage::disk('local')->download($path, basename($path));
    }

    #[OA\Get(
        path: '/api/v1/hr/benefits/employees/{employee}/eligible-types',
        summary: 'List benefits an employee is currently eligible for',
        description: 'Use this to choose a benefit before submitting a request on the employee’s behalf. The employee ID is the employees table ID, as returned by the HR employees API.',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'employee', in: 'path', description: 'Employee ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Eligible benefits fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Active employee not found'),
        ]
    )]
    public function eligibleTypes(int $employee, BenefitEligibilityService $eligibilityService): JsonResponse
    {
        $activeEmployee = Employee::query()->where('status', 1)->find($employee);

        if ($activeEmployee === null) {
            return $this->errorResponse('Active employee not found.', 404);
        }

        return $this->successResponse(
            $eligibilityService->eligibleTypesFor($activeEmployee)
                ->map(fn (BenefitType $benefitType): array => $this->typePayload($benefitType))
                ->values()
                ->all(),
            'Eligible benefits fetched successfully.',
        );
    }

    #[OA\Get(
        path: '/api/v1/hr/benefits/requests',
        summary: 'List all employee benefit requests',
        description: 'The response includes total_count_{status} and total_amount_{status} for each status, including paid, across all filtered pages.',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'query', description: 'Filter by employee ID.', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'day', in: 'query', description: 'Filter by request day of month (1-31).', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 31)),
            new OA\Parameter(name: 'year', in: 'query', description: 'Filter by request year.', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 9999)),
            new OA\Parameter(name: 'month', in: 'query', description: 'Filter by request month (1–12).', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 12)),
            new OA\Parameter(name: 'status', in: 'query', description: 'Filter by request status.', required: false, schema: new OA\Schema(type: 'string', enum: BenefitRequestStatus::REQUEST_STATUSES)),
            new OA\Parameter(name: 'dateFilter', in: 'query', description: 'Filter by today, this_month, last_month, or an exact date in YYYY-MM-DD format.', required: false, schema: new OA\Schema(type: 'string', example: 'this_month')),
            new OA\Parameter(name: 'search', in: 'query', description: 'Match the request number, benefit name or code, or the employee name, number or code.', required: false, schema: new OA\Schema(type: 'string', maxLength: 100)),
            new OA\Parameter(name: 'benefitId', in: 'query', description: 'Filter by benefit type ID.', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', description: 'Number of requests per page (1–100, default 15).', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 15)),
            new OA\Parameter(name: 'page', in: 'query', description: 'Pagination page number.', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Benefit requests fetched successfully',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'data', properties: [
                        new OA\Property(property: 'requests', type: 'array', items: new OA\Items(
                            required: ['approved_at', 'paid_at'],
                            properties: [
                                new OA\Property(property: 'approved_at', description: 'Recorded approval time, or null.', type: 'string', format: 'date-time', nullable: true),
                                new OA\Property(property: 'paid_at', description: 'Recorded payment time, or null.', type: 'string', format: 'date-time', nullable: true),
                            ],
                            type: 'object',
                        )),
                    ], type: 'object'),
                ], type: 'object'),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 422, description: 'Invalid query parameters'),
        ]
    )]
    public function requests(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'employeeId' => ['nullable', 'integer', 'min:1'],
            'day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'year' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'status' => ['nullable', Rule::in(BenefitRequestStatus::REQUEST_STATUSES)],
            'dateFilter' => [
                'nullable',
                'string',
                'max:20',
                Rule::when(
                    ! in_array($request->input('dateFilter'), ['all', 'today', 'this_month', 'last_month'], true),
                    ['date_format:Y-m-d'],
                ),
            ],
            'search' => ['nullable', 'string', 'max:100'],
            'benefitId' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = BenefitRequest::query()
            ->with([
                'benefitType:id,name,code',
                'employee:id,user_id,emp_num,employee_code',
                'employee.user:id,name',
                'approvalStatuses:id,benefit_request_id,status,done_on,comments',
            ])
            ->when(
                isset($filters['employeeId']),
                fn (Builder $query) => $query->where('employee_id', (int) $filters['employeeId']),
            )
            ->when(
                isset($filters['year']),
                fn (Builder $query) => $query->whereYear('request_date', (int) $filters['year']),
            )
            ->when(
                isset($filters['month']),
                fn (Builder $query) => $query->whereMonth('request_date', (int) $filters['month']),
            )
            ->when(
                isset($filters['day']),
                fn (Builder $query) => $query->whereDay('request_date', (int) $filters['day']),
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(
                isset($filters['benefitId']),
                fn (Builder $query) => $query->where('benefit_type_id', (int) $filters['benefitId']),
            )
            ->when(
                filled($filters['dateFilter'] ?? null) && $filters['dateFilter'] !== 'all',
                function (Builder $query) use ($filters): void {
                    $dateFilter = $filters['dateFilter'];

                    if ($dateFilter === 'today') {
                        $query->whereDate('request_date', today()->toDateString());
                    } elseif ($dateFilter === 'this_month') {
                        $query->whereBetween('request_date', [
                            today()->startOfMonth()->toDateString(),
                            today()->endOfMonth()->toDateString(),
                        ]);
                    } elseif ($dateFilter === 'last_month') {
                        $query->whereBetween('request_date', [
                            today()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                            today()->subMonthNoOverflow()->endOfMonth()->toDateString(),
                        ]);
                    } else {
                        $query->whereDate('request_date', $dateFilter);
                    }
                },
            )
            ->when(
                filled($filters['search'] ?? null),
                function (Builder $query) use ($filters): void {
                    $search = trim((string) $filters['search']);
                    $employeeIds = Employee::query()
                        ->where(function (Builder $employeeQuery) use ($search): void {
                            $employeeQuery->where('emp_num', 'like', "%{$search}%")
                                ->orWhere('employee_code', 'like', "%{$search}%")
                                ->orWhereHas('user', fn (Builder $userQuery) => $userQuery->where('name', 'like', "%{$search}%"));
                        })
                        ->pluck('id');

                    $query->where(function (Builder $query) use ($search, $employeeIds): void {
                        $query->where('request_no', 'like', "%{$search}%")
                            ->orWhereHas('benefitType', function (Builder $benefitTypeQuery) use ($search): void {
                                $benefitTypeQuery->where('name', 'like', "%{$search}%")
                                    ->orWhere('code', 'like', "%{$search}%");
                            })
                            ->orWhereIn('employee_id', $employeeIds);
                    });
                },
            );

        $statusTotals = $this->statusTotals(clone $query);
        $requests = $query
            ->orderByDesc('request_date')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->through(fn (BenefitRequest $benefitRequest): array => [
                'id' => $benefitRequest->id,
                'request_no' => $benefitRequest->request_no,
                'request_date' => $benefitRequest->request_date->toDateString(),
                'status' => $benefitRequest->status,
                'approved_at' => $benefitRequest->approvedAt()?->toISOString(),
                'paid_at' => $benefitRequest->paidAt()?->toISOString(),
                'amount' => $benefitRequest->amount,
                'currency' => $benefitRequest->currency,
                'is_imported' => $benefitRequest->is_imported,
                'benefit_type' => [
                    'id' => $benefitRequest->benefit_type_id,
                    'name' => $benefitRequest->benefitType?->name,
                    'code' => $benefitRequest->benefitType?->code,
                ],
                'employee' => $this->employeePayload($benefitRequest),
            ]);

        return $this->successPaginatedResponse(
            $requests,
            'requests',
            'Benefit requests fetched successfully.',
            200,
            $statusTotals,
        );
    }

    /**
     * @return array<string, float|int>
     */
    private function statusTotals(Builder $query): array
    {
        $baseQuery = (clone $query)
            ->reorder()
            ->setEagerLoads([]);

        $totalsByStatus = (clone $baseQuery)
            ->selectRaw('
                status,
                COUNT(*) AS status_count,
                COALESCE(SUM(amount), 0) AS status_amount,
                COALESCE(SUM(net_amount), 0) AS status_net_amount,
                COALESCE(SUM(CASE WHEN COALESCE(net_amount, 0) > 0 AND COALESCE(amount, 0) > COALESCE(net_amount, 0) THEN COALESCE(amount, 0) - COALESCE(net_amount, 0) ELSE 0 END), 0) AS deduction_amount,
                SUM(CASE WHEN COALESCE(net_amount, 0) > 0 AND COALESCE(amount, 0) > COALESCE(net_amount, 0) THEN 1 ELSE 0 END) AS deduction_count
            ')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $totals = [
            'total_amount_claim' => 0.0,
            'total_count_claim' => 0,
            'total_amount_otp' => 0.0,
            'total_count_otp' => 0,
            'total_amount_deductions' => 0.0,
            'total_count_deductions' => 0,
        ];

        foreach (BenefitRequestStatus::ALL_STATUSES as $status) {
            $statusTotals = $totalsByStatus->get($status);
            $count = (int) ($statusTotals?->status_count ?? 0);
            $amount = round((float) ($statusTotals?->status_amount ?? 0), 2);
            $netAmount = round((float) ($statusTotals?->status_net_amount ?? 0), 2);

            $totals["total_amount_{$status}"] = match ($status) {
                'paid', 'rejected' => $netAmount,
                default => $amount,
            };
            $totals["total_count_{$status}"] = $count;

            if ($status === BenefitRequestStatus::Approved->value) {
                $totals['total_amount_otp'] = $netAmount;
                $totals['total_count_otp'] = $count;
            }

            if (! in_array($status, [BenefitRequestStatus::Rejected->value, BenefitRequestStatus::Submitted->value], true)) {
                $totals['total_amount_deductions'] = round($totals['total_amount_deductions'] + (float) ($statusTotals?->deduction_amount ?? 0), 2);
                $totals['total_count_deductions'] += (int) ($statusTotals?->deduction_count ?? 0);
            }
        }

        $currentYearClaims = (clone $baseQuery)
            ->whereYear('request_date', now()->year)
            ->selectRaw('COUNT(*) AS claim_count, COALESCE(SUM(amount), 0) AS claim_amount')
            ->first();

        $totals['total_amount_claim'] = round((float) ($currentYearClaims?->claim_amount ?? 0), 2);
        $totals['total_count_claim'] = (int) ($currentYearClaims?->claim_count ?? 0);

        $approvedRow = $totalsByStatus->get(BenefitRequestStatus::Approved->value);
        $paidRow = $totalsByStatus->get(BenefitRequestStatus::Paid->value);

        $totals['total_amount_approved'] = round(
            (float) ($approvedRow?->status_amount ?? 0) + (float) ($paidRow?->status_amount ?? 0),
            2,
        );
        $totals['total_count_approved'] = (int) ($approvedRow?->status_count ?? 0) + (int) ($paidRow?->status_count ?? 0);

        return $totals;
    }

    #[OA\Get(
        path: '/api/v1/hr/benefits/requests/{benefitRequest}',
        summary: 'Get a benefit request',
        description: 'Returns the employee, documents with download URLs, and the full review history.',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'benefitRequest', in: 'path', description: 'Benefit request ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Benefit request fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Benefit request not found'),
        ]
    )]
    public function showRequest(BenefitRequest $benefitRequest): JsonResponse
    {
        return $this->successResponse(
            ['request' => $this->requestPayload($benefitRequest)],
            'Benefit request fetched successfully.',
        );
    }

    #[OA\Post(
        path: '/api/v1/hr/benefits/requests',
        summary: 'Submit a benefit request on behalf of an employee',
        description: 'Applies the same eligibility, document and duplicate checks as the employee API. The request is submitted for normal review and HR is recorded as the submitter. Choose benefits from the employee’s eligible-types endpoint.',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['employee_id', 'benefit_type_id', 'description', 'documents'],
                    properties: [
                        new OA\Property(property: 'employee_id', type: 'integer', description: 'Active employee ID.', example: 1),
                        new OA\Property(property: 'benefit_type_id', type: 'integer', example: 1),
                        new OA\Property(property: 'relationship', type: 'string', description: 'Required for dependent benefits; must be an allowed relationship.', example: 'wife'),
                        new OA\Property(property: 'description', type: 'string', example: 'Annual benefit claim.'),
                        new OA\Property(
                            property: 'documents',
                            type: 'array',
                            minItems: 1,
                            description: 'Include all documents configured as required for the selected benefit.',
                            items: new OA\Items(
                                type: 'object',
                                required: ['name', 'file'],
                                properties: [
                                    new OA\Property(property: 'name', type: 'string', description: 'A document name configured for the selected benefit.', example: 'approved claim form'),
                                    new OA\Property(property: 'file', type: 'string', format: 'binary', description: 'PDF, JPG, JPEG, or PNG file up to 10 MB. The approved claim form must be a PDF.'),
                                ],
                            ),
                        ),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Benefit request submitted successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 422, description: 'Validation or eligibility requirements were not met'),
        ]
    )]
    public function storeRequest(
        Request $request,
        BenefitRequestService $benefitRequestService,
    ): JsonResponse {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:salescrm.employees,id'],
        ]);
        $employee = Employee::query()
            ->where('status', 1)
            ->find((int) $validated['employee_id']);

        if ($employee === null) {
            throw ValidationException::withMessages([
                'employee_id' => ['Select an active employee.'],
            ]);
        }

        $benefitRequest = $benefitRequestService->submitFromRequest(
            $request,
            $employee,
            $this->actorId($request),
        );

        return $this->successResponse(
            ['request' => $this->requestPayload($benefitRequest)],
            'Benefit request submitted on behalf of employee.',
            201,
        );
    }

    #[OA\Post(
        path: '/api/v1/hr/benefits/requests/{benefitRequest}/approve',
        summary: 'Approve a submitted benefit request',
        description: 'Records the approved amount and currency, approves the documents, and adds an approved watermark to the claim form PDF.',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'benefitRequest', in: 'path', description: 'Benefit request ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['amount', 'currency'],
                properties: [
                    new OA\Property(property: 'amount', type: 'number', format: 'float', minimum: 0.01, example: 1500.5),
                    new OA\Property(property: 'currency', type: 'string', minLength: 3, maxLength: 3, example: 'AED'),
                    new OA\Property(property: 'comments', type: 'string', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Benefit request approved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Benefit request not found'),
            new OA\Response(response: 422, description: 'Validation error or the request is not awaiting review'),
        ]
    )]
    public function approve(
        Request $request,
        BenefitRequest $benefitRequest,
        BenefitApprovalService $approvalService,
    ): JsonResponse {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999.99'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        $approvalService->approve(
            $benefitRequest,
            $this->actorId($request),
            (string) $validated['amount'],
            $validated['currency'],
            $validated['comments'] ?? null,
        );

        return $this->successResponse(
            ['request' => $this->requestPayload($benefitRequest->refresh())],
            'Benefit request approved successfully.',
        );
    }

    #[OA\Post(
        path: '/api/v1/hr/benefits/requests/{benefitRequest}/reject',
        summary: 'Reject a submitted benefit request',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'benefitRequest', in: 'path', description: 'Benefit request ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['comments'],
                properties: [
                    new OA\Property(property: 'comments', type: 'string', description: 'Reason for rejecting the request.', example: 'Documents are not legible.'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Benefit request rejected successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Benefit request not found'),
            new OA\Response(response: 422, description: 'Validation error or the request is not awaiting review'),
        ]
    )]
    public function reject(
        Request $request,
        BenefitRequest $benefitRequest,
        BenefitApprovalService $approvalService,
    ): JsonResponse {
        $validated = $request->validate([
            'comments' => ['required', 'string', 'max:2000'],
        ]);

        $approvalService->reject(
            $benefitRequest,
            $this->actorId($request),
            $validated['comments'],
        );

        return $this->successResponse(
            ['request' => $this->requestPayload($benefitRequest->refresh())],
            'Benefit request rejected successfully.',
        );
    }

    #[OA\Post(
        path: '/api/v1/hr/benefits/requests/{benefitRequest}/complete',
        summary: 'Mark an approved benefit request as paid',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'benefitRequest', in: 'path', description: 'Benefit request ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Benefit request marked paid successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Benefit request not found'),
            new OA\Response(response: 422, description: 'Only approved requests can be marked paid'),
        ]
    )]
    public function complete(
        Request $request,
        BenefitRequest $benefitRequest,
        BenefitApprovalService $approvalService,
    ): JsonResponse {
        $approvalService->complete($benefitRequest, $this->actorId($request));

        return $this->successResponse(
            ['request' => $this->requestPayload($benefitRequest->refresh())],
            'Benefit request marked paid successfully.',
        );
    }

    #[OA\Get(
        path: '/api/v1/hr/benefits/requests/{benefitRequest}/documents/{benefitDocument}',
        summary: 'Download a document attached to a benefit request',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'benefitRequest', in: 'path', description: 'Benefit request ID.', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'benefitDocument', in: 'path', description: 'Benefit document ID.', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Benefit document downloaded successfully',
                content: new OA\MediaType(mediaType: 'application/octet-stream', schema: new OA\Schema(type: 'string', format: 'binary')),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Benefit document not found or unavailable'),
        ]
    )]
    public function downloadDocument(
        int $benefitRequest,
        int $benefitDocument,
    ): StreamedResponse|JsonResponse {
        $document = BenefitDocument::query()
            ->where('benefit_request_id', $benefitRequest)
            ->find($benefitDocument);

        if ($document === null || ! Storage::disk('local')->exists($document->document_file)) {
            return $this->errorResponse('Benefit document not found.', 404);
        }

        return Storage::disk('local')->download(
            $document->document_file,
            basename($document->document_file),
        );
    }

    #[OA\Get(
        path: '/api/v1/hr/benefits/requests/import/template',
        summary: 'Download the current-year benefit history import template',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        parameters: [
            new OA\Parameter(name: 'format', in: 'query', description: 'Template format: xlsx (default) or csv.', required: false, schema: new OA\Schema(type: 'string', enum: ['xlsx', 'csv'], default: 'xlsx')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Template download (.xlsx or .csv)'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 404, description: 'Unsupported format'),
        ]
    )]
    public function downloadImportTemplate(
        Request $request,
        BenefitRequestImportService $importService,
    ): Response|JsonResponse {
        $format = strtolower((string) $request->query('format', 'xlsx'));

        if ($format === 'csv') {
            return response($importService->generateTemplateCsv(), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="benefit_requests_import_template.csv"',
            ]);
        }

        if ($format !== 'xlsx') {
            return $this->errorResponse('Unsupported template format.', 404);
        }

        return response($importService->generateTemplateExcel(), 200, [
            'Content-Type' => Xlsx::MIME_TYPE,
            'Content-Disposition' => 'attachment; filename="benefit_requests_import_template.xlsx"',
        ]);
    }

    #[OA\Post(
        path: '/api/v1/hr/benefits/requests/import',
        summary: 'Bulk import current-year benefit history',
        description: 'Upload a CSV file or the provided XLSX template. The import is all-or-nothing: if any row is invalid or a duplicate, nothing is imported and the row errors are returned. Attachments are not imported.',
        security: [['sanctum' => []]],
        tags: ['HR Benefits'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['file'],
                    properties: [
                        new OA\Property(property: 'file', type: 'string', format: 'binary', description: 'CSV or XLSX file up to 5 MB.'),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Benefit requests imported successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (HR or admin required)'),
            new OA\Response(response: 422, description: 'File or row validation errors; nothing was imported'),
        ]
    )]
    public function import(
        Request $request,
        BenefitRequestImportService $importService,
    ): JsonResponse {
        $request->validate([
            'file' => [
                'required',
                'file',
                'extensions:csv,txt,xlsx',
                'max:5120',
            ],
        ]);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'file' => 'Choose a CSV or XLSX file to import.',
            ]);
        }

        $importedCount = $importService->importFile($file, $this->actorId($request));

        return $this->successResponse(
            ['imported_count' => $importedCount],
            "Successfully imported {$importedCount} benefit requests.",
        );
    }

    private function actorId(Request $request): int
    {
        $user = $request->user();

        abort_unless($user !== null, 401);

        return (int) $user->getAuthIdentifier();
    }

    /**
     * @return array<string, mixed>
     */
    private function typePayload(BenefitType $benefitType): array
    {
        return [
            'id' => $benefitType->id,
            'organisation_id' => $benefitType->organisation_id,
            'organisation' => $benefitType->organisation?->org_name,
            'name' => $benefitType->name,
            'code' => $benefitType->code,
            'applies_to' => $benefitType->applies_to,
            'claim_count' => $benefitType->claim_count,
            'minimum_service_year' => $benefitType->minimum_service_year,
            'marital_status' => $benefitType->marital_status,
            'allowed_relationships' => $benefitType->allowed_relationships ?? [],
            'allowed_documents' => $benefitType->allowed_documents ?? [],
            'status' => $benefitType->status,
            'claim_form_url' => $benefitType->claim_form_file === null
                ? null
                : route('api.v1.hr.benefits.types.claim-form', $benefitType),
            'requests_count' => $benefitType->requests_count ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPayload(BenefitRequest $benefitRequest): array
    {
        $benefitRequest->load([
            'benefitType:id,name,code',
            'employee:id,user_id,emp_num,employee_code,designation',
            'employee.user:id,name,email',
            'importedByUser:id,name',
            'documents',
            'approvalStatuses.doneByUser:id,name',
        ]);

        return [
            'id' => $benefitRequest->id,
            'request_no' => $benefitRequest->request_no,
            'request_date' => $benefitRequest->request_date->toDateString(),
            'description' => $benefitRequest->remarks,
            'status' => $benefitRequest->status,
            'approved_at' => $benefitRequest->approvedAt()?->toISOString(),
            'paid_at' => $benefitRequest->paidAt()?->toISOString(),
            'amount' => $benefitRequest->amount,
            'currency' => $benefitRequest->currency,
            'relationship' => $benefitRequest->relationship,
            'is_imported' => $benefitRequest->is_imported,
            'imported_by' => $benefitRequest->importedByUser?->name,
            'benefit_type' => [
                'id' => $benefitRequest->benefit_type_id,
                'name' => $benefitRequest->benefitType?->name,
                'code' => $benefitRequest->benefitType?->code,
            ],
            'employee' => $this->employeePayload($benefitRequest),
            'documents' => $benefitRequest->documents->map(fn (BenefitDocument $document): array => [
                'id' => $document->id,
                'name' => $document->document_name,
                'status' => $document->status,
                'expiry_date' => $document->expiry_date?->toDateString(),
                'download_url' => route('api.v1.hr.benefits.requests.documents.download', [
                    'benefitRequest' => $benefitRequest->id,
                    'benefitDocument' => $document->id,
                ]),
            ])->all(),
            'history' => $benefitRequest->approvalStatuses->map(fn (BenefitApprovalStatus $status): array => [
                'status' => $status->status,
                'comments' => $status->comments,
                'date' => $status->done_on->toDateTimeString(),
                'done_by' => $status->getRelation('doneByUser') instanceof SalesCrmUser
                    ? $status->getRelation('doneByUser')->name
                    : 'HR',
            ])->all(),
        ];
    }

    /**
     * @return array{id: int|null, name: string, code: string|null, designation: string|null, email: string|null}
     */
    private function employeePayload(BenefitRequest $benefitRequest): array
    {
        $employee = $benefitRequest->getRelation('employee');

        if (! $employee instanceof Employee) {
            return [
                'id' => null,
                'name' => 'Employee',
                'code' => null,
                'designation' => null,
                'email' => null,
            ];
        }

        $user = $employee->getRelation('user');

        return [
            'id' => $employee->id,
            'name' => $user instanceof SalesCrmUser ? $user->name : 'Employee',
            'code' => $employee->employee_code ?? $employee->emp_num,
            'designation' => $employee->designation,
            'email' => $user instanceof SalesCrmUser ? $user->email : null,
        ];
    }
}
