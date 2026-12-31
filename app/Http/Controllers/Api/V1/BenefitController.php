<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BenefitApprovalStatus;
use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\SalesCrm\Employee;
use App\Services\BenefitEligibilityService;
use App\Services\BenefitRequestService;
use App\Support\BenefitRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BenefitController extends Controller
{
    #[OA\Get(
        path: '/api/v1/benefits',
        summary: 'List benefits eligible for the authenticated employee',
        description: 'Returns active benefits available to the employee based on their eligibility.',
        security: [['sanctum' => []]],
        tags: ['Benefits'],
        responses: [
            new OA\Response(response: 200, description: 'Eligible benefits fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Employee record not found'),
        ]
    )]
    public function index(Request $request, BenefitEligibilityService $eligibilityService): JsonResponse
    {
        $employee = $this->employeeFor($request);

        if ($employee instanceof JsonResponse) {
            return $employee;
        }

        return $this->successResponse(
            $eligibilityService->eligibleTypesFor($employee),
            'Eligible benefits fetched successfully.',
        );
    }

    #[OA\Get(
        path: '/api/v1/benefits/statuses',
        summary: 'List benefit request status values, labels, and employee request counts',
        security: [['sanctum' => []]],
        tags: ['Benefits'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Benefit statuses fetched successfully',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'statusCode', type: 'integer', example: 200),
                    new OA\Property(property: 'message', type: 'string'),
                    new OA\Property(property: 'data', properties: [
                        new OA\Property(property: 'statuses', type: 'array', items: new OA\Items(
                            required: ['value', 'label', 'total_count'],
                            properties: [
                                new OA\Property(property: 'value', type: 'string', enum: BenefitRequestStatus::ALL_STATUSES, example: 'paid'),
                                new OA\Property(property: 'label', type: 'string', example: 'Paid'),
                                new OA\Property(property: 'total_count', type: 'integer', example: 2),
                            ],
                            type: 'object',
                        )),
                    ], type: 'object'),
                ], type: 'object'),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function statuses(Request $request): JsonResponse
    {
        $user = $request->user();
        $employeeId = $user
            ? Employee::query()->where('user_id', $user->getAuthIdentifier())->value('id')
            : null;

        $countsByStatus = $employeeId
            ? BenefitRequest::query()
                ->where('employee_id', $employeeId)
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
                BenefitRequestStatus::ALL_STATUSES,
            ),
        ], 'Benefit statuses fetched successfully.');
    }

    #[OA\Get(
        path: '/api/v1/benefits/requests',
        summary: 'List the authenticated employee’s benefit requests',
        description: 'Each request includes approved_at and paid_at as ISO 8601 timestamps, or null when unavailable. The response includes total_count_{status}, total_amount_{status}, and currency_{status} for each status across all pages matching the date filters. The status filter affects the request list and pagination only. Currency is null if there are no amounts or the amounts have mixed or missing currencies.',
        security: [['sanctum' => []]],
        tags: ['Benefits'],
        parameters: [
            new OA\Parameter(
                name: 'status',
                in: 'query',
                description: 'Filter the request list by status without changing the status totals.',
                required: false,
                schema: new OA\Schema(
                    type: 'string',
                    enum: BenefitRequestStatus::ALL_STATUSES,
                ),
            ),
            new OA\Parameter(name: 'day', in: 'query', description: 'Filter by request day of month (1-31).', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 31)),
            new OA\Parameter(name: 'month', in: 'query', description: 'Filter by request month (1-12).', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 12)),
            new OA\Parameter(name: 'year', in: 'query', description: 'Filter by request year.', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 9999)),
            new OA\Parameter(
                name: 'per_page',
                in: 'query',
                description: 'Number of requests per page (1–100, default 15).',
                required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 15),
            ),
            new OA\Parameter(
                name: 'page',
                in: 'query',
                description: 'Pagination page number.',
                required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1, default: 1),
            ),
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
            new OA\Response(response: 404, description: 'Employee record not found'),
            new OA\Response(response: 422, description: 'Invalid query parameters'),
        ]
    )]
    public function requests(Request $request): JsonResponse
    {
        $employee = $this->employeeFor($request);

        if ($employee instanceof JsonResponse) {
            return $employee;
        }

        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(BenefitRequestStatus::class)],
            'day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'year' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = BenefitRequest::query()
            ->with([
                'benefitType:id,name,code,applies_to',
                'documents',
                'approvalStatuses.doneByUser:id,name',
            ])
            ->where('employee_id', $employee->id)
            ->orderByDesc('request_date')
            ->orderByDesc('id');

        $query
            ->when(isset($validated['day']), fn (Builder $query) => $query->whereDay('request_date', (int) $validated['day']))
            ->when(isset($validated['month']), fn (Builder $query) => $query->whereMonth('request_date', (int) $validated['month']))
            ->when(isset($validated['year']), fn (Builder $query) => $query->whereYear('request_date', (int) $validated['year']));

        $statusTotals = $this->statusTotals(clone $query);

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $requests = $query->paginate((int) ($validated['per_page'] ?? 15))
            ->through(function (BenefitRequest $benefitRequest): array {
                $approvedAt = $benefitRequest->approvedAt()?->toISOString();
                $paidAt = $benefitRequest->paidAt()?->toISOString();

                return [
                    ...$this->renameStatusDates($benefitRequest)->toArray(),
                    'approved_at' => $approvedAt,
                    'paid_at' => $paidAt,
                ];
            });

        return $this->successPaginatedResponse(
            $requests,
            'requests',
            'Benefit requests fetched successfully.',
            200,
            $statusTotals,
        );
    }

    #[OA\Post(
        path: '/api/v1/benefits/requests',
        summary: 'Submit a benefit request',
        description: 'Submit a claim with every document required by the selected benefit. The approved claim form, when required, must be a PDF.',
        security: [['sanctum' => []]],
        tags: ['Benefits'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['benefit_type_id', 'description', 'documents'],
                    properties: [
                        new OA\Property(property: 'benefit_type_id', type: 'integer', example: 1),
                        new OA\Property(
                            property: 'relationship',
                            type: 'string',
                            description: 'Required for dependent benefits; must be an allowed relationship.',
                            example: 'wife',
                        ),
                        new OA\Property(property: 'description', type: 'string', example: 'Annual benefit claim.'),
                        new OA\Property(
                            property: 'documents',
                            type: 'array',
                            minItems: 1,
                            description: 'Include all documents configured as required for the selected benefit.',
                            items: new OA\Items(
                                type: 'object',
                                required: ['file'],
                                properties: [
                                    new OA\Property(
                                        property: 'name',
                                        type: 'string',
                                        description: 'Optional. A document name configured for the selected benefit. When omitted, files are matched in order to the benefit\'s required documents (allowed_documents).',
                                        example: 'approved claim form',
                                    ),
                                    new OA\Property(
                                        property: 'file',
                                        type: 'string',
                                        format: 'binary',
                                        description: 'PDF, JPG, JPEG, or PNG file up to 10 MB.',
                                    ),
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
            new OA\Response(response: 404, description: 'Employee record or benefit type not found'),
            new OA\Response(response: 422, description: 'Validation or eligibility requirements were not met'),
        ]
    )]
    public function store(
        Request $request,
        BenefitRequestService $benefitRequestService,
    ): JsonResponse {
        $employee = $this->employeeFor($request);

        if ($employee instanceof JsonResponse) {
            return $employee;
        }

        $benefitRequest = $benefitRequestService->submitFromRequest(
            $request,
            $employee,
            (int) $request->user()->getAuthIdentifier(),
        );

        return $this->successResponse([
            'request' => $this->renameStatusDates($benefitRequest),
        ], 'Benefit request submitted successfully.', 201);
    }

    #[OA\Get(
        path: '/api/v1/benefits/requests/{id}',
        summary: 'Get a benefit request',
        security: [['sanctum' => []]],
        tags: ['Benefits'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                description: 'Benefit request ID.',
                required: true,
                schema: new OA\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Benefit request fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Benefit request not found'),
        ]
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $employee = $this->employeeFor($request);

        if ($employee instanceof JsonResponse) {
            return $employee;
        }

        $benefitRequest = BenefitRequest::query()
            ->with([
                'benefitType:id,name,code,applies_to',
                'documents',
                'approvalStatuses.doneByUser:id,name',
            ])
            ->where('employee_id', $employee->id)
            ->find($id);

        if ($benefitRequest === null) {
            return $this->errorResponse('Benefit request not found.', 404);
        }

        return $this->successResponse([
            'request' => $this->renameStatusDates($benefitRequest),
        ], 'Benefit request fetched successfully.');
    }

    private function renameStatusDates(BenefitRequest $benefitRequest): BenefitRequest
    {
        if ($benefitRequest->relationLoaded('approvalStatuses')) {
            $benefitRequest->setRelation(
                'approvalStatuses',
                $benefitRequest->approvalStatuses->map(function (BenefitApprovalStatus $status): array {
                    $statusPayload = $status->toArray();
                    $statusPayload['date'] = $statusPayload['done_on'];
                    unset($statusPayload['done_on']);

                    return $statusPayload;
                }),
            );
        }

        return $benefitRequest;
    }

    /**
     * @return array<string, float|int|string|null>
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
            ->selectRaw("MIN(CASE WHEN amount IS NOT NULL THEN COALESCE(currency, '') END) AS min_currency")
            ->selectRaw("MAX(CASE WHEN amount IS NOT NULL THEN COALESCE(currency, '') END) AS max_currency")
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
            $currency = $statusTotals?->min_currency;
            $count = (int) ($statusTotals?->status_count ?? 0);
            $amount = round((float) ($statusTotals?->status_amount ?? 0), 2);
            $netAmount = round((float) ($statusTotals?->status_net_amount ?? 0), 2);

            $totals["total_amount_{$status}"] = match ($status) {
                'paid', 'rejected' => $netAmount,
                default => $amount,
            };
            $totals["total_count_{$status}"] = $count;
            $totals["currency_{$status}"] = $currency !== '' && $currency === $statusTotals?->max_currency ? $currency : null;

            if ($status === BenefitRequestStatus::Approved->value) {
                $totals['total_amount_otp'] = $netAmount;
                $totals['total_count_otp'] = $count;
            }

            if (! in_array($status, [BenefitRequestStatus::Rejected->value, BenefitRequestStatus::Submitted->value], true)) {
                $totals['total_amount_deductions'] = round($totals['total_amount_deductions'] + (float) ($statusTotals?->deduction_amount ?? 0), 2);
                $totals['total_count_deductions'] += (int) ($statusTotals?->deduction_count ?? 0);
            }
        }

        // Current year's sum of amounts (all statuses)
        $currentYearClaims = (clone $baseQuery)
            ->whereYear('request_date', now()->year)
            ->selectRaw('COUNT(*) AS claim_count, COALESCE(SUM(amount), 0) AS claim_amount')
            ->first();

        $totals['total_amount_claim'] = round((float) ($currentYearClaims?->claim_amount ?? 0), 2);
        $totals['total_count_claim'] = (int) ($currentYearClaims?->claim_count ?? 0);

        // Total Approved = Paid + Approved (not yet paid), using amount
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
        path: '/api/v1/benefits/types/{benefitType}/claim-form',
        summary: 'Download an eligible benefit’s claim form',
        security: [['sanctum' => []]],
        tags: ['Benefits'],
        parameters: [
            new OA\Parameter(
                name: 'benefitType',
                in: 'path',
                description: 'Benefit type ID.',
                required: true,
                schema: new OA\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Claim form downloaded successfully',
                content: new OA\MediaType(
                    mediaType: 'application/octet-stream',
                    schema: new OA\Schema(type: 'string', format: 'binary'),
                ),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Benefit is ineligible or its claim form is unavailable'),
        ]
    )]
    public function claimForm(
        Request $request,
        BenefitType $benefitType,
        BenefitEligibilityService $eligibilityService,
    ): StreamedResponse|JsonResponse {
        $employee = $this->employeeFor($request);

        if ($employee instanceof JsonResponse) {
            return $employee;
        }

        $eligibleType = $eligibilityService->eligibleTypesFor($employee)
            ->firstWhere('id', $benefitType->id);

        if ($eligibleType === null || $benefitType->claim_form_file === null) {
            return $this->errorResponse('Claim form not found.', 404);
        }

        if (! Storage::disk('local')->exists($benefitType->claim_form_file)) {
            return $this->errorResponse('Claim form file is not available.', 404);
        }

        return Storage::disk('local')->download(
            $benefitType->claim_form_file,
            basename($benefitType->claim_form_file),
        );
    }

    #[OA\Get(
        path: '/api/v1/benefits/requests/{benefitRequest}/documents/{benefitDocument}',
        summary: 'Download a document attached to the authenticated employee’s benefit request',
        security: [['sanctum' => []]],
        tags: ['Benefits'],
        parameters: [
            new OA\Parameter(
                name: 'benefitRequest',
                in: 'path',
                description: 'Benefit request ID.',
                required: true,
                schema: new OA\Schema(type: 'integer'),
            ),
            new OA\Parameter(
                name: 'benefitDocument',
                in: 'path',
                description: 'Benefit document ID.',
                required: true,
                schema: new OA\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Benefit document downloaded successfully',
                content: new OA\MediaType(
                    mediaType: 'application/octet-stream',
                    schema: new OA\Schema(type: 'string', format: 'binary'),
                ),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Benefit document not found or unavailable'),
        ]
    )]
    public function downloadDocument(
        Request $request,
        int $benefitRequest,
        int $benefitDocument,
    ): StreamedResponse|JsonResponse {
        $employee = $this->employeeFor($request);

        if ($employee instanceof JsonResponse) {
            return $employee;
        }

        $document = BenefitDocument::query()
            ->where('benefit_request_id', $benefitRequest)
            ->whereHas('benefitRequest', fn ($query) => $query->where('employee_id', $employee->id))
            ->find($benefitDocument);

        if ($document === null) {
            return $this->errorResponse('Benefit document not found.', 404);
        }

        if (! Storage::disk('local')->exists($document->document_file)) {
            return $this->errorResponse('Benefit document file is not available.', 404);
        }

        return Storage::disk('local')->download(
            $document->document_file,
            basename($document->document_file),
        );
    }

    private function employeeFor(Request $request): Employee|JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::query()
            ->where('user_id', $user->getAuthIdentifier())
            ->first();

        if ($employee === null) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        return $employee;
    }
}
