<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BenefitRequest;
use App\Models\Deduction;
use App\Models\DeductionHistory;
use App\Models\DeductionRecovery;
use App\Models\DeductionType;
use App\Models\MonthlySalary;
use App\Models\Reward;
use App\Models\SalesCrm\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

class DeductionController extends Controller
{
    #[OA\Get(
        path: '/api/v1/deductions/statuses',
        summary: 'List deduction status values and labels',
        security: [['sanctum' => []]],
        tags: ['Deductions'],
        responses: [
            new OA\Response(response: 200, description: 'Deduction statuses fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function statuses(): JsonResponse
    {
        return $this->successResponse([
            'statuses' => array_map(
                fn (string $status): array => ['value' => $status, 'label' => ucfirst($status)],
                Deduction::STATUSES,
            ),
        ], 'Deduction statuses fetched successfully.');
    }

    #[OA\Get(
        path: '/api/v1/deductions/types',
        summary: 'List active deduction types',
        security: [['sanctum' => []]],
        tags: ['Deductions'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 100)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Deduction types fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function types(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $types = DeductionType::query()
            ->where('status', 1)
            ->when(
                filled($filters['search'] ?? null),
                function (Builder $query) use ($filters): void {
                    $search = trim((string) $filters['search']);
                    $query->where(function (Builder $q) use ($search): void {
                        $q->where('deduction_name', 'like', "%{$search}%")
                            ->orWhere('short_code', 'like', "%{$search}%");
                    });
                },
            )
            ->orderBy('deduction_name')
            ->get(['id', 'deduction_name', 'short_code', 'details']);

        return $this->successResponse($types, 'Deduction types fetched successfully.');
    }

    #[OA\Get(
        path: '/api/v1/deductions',
        summary: 'List authenticated employee deductions with recovery summary',
        security: [['sanctum' => []]],
        tags: ['Deductions'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'active', 'completed', 'cancelled'])),
            new OA\Parameter(name: 'deduction_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Employee deductions fetched successfully'),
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

        $employee = Employee::query()->where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $query = Deduction::query()
            ->with(['deductionType:id,deduction_name,short_code'])
            ->withSum('recoveries', 'recovered_amount')
            ->where('employee_id', $employee->id);

        $this->applyFilters($query, $request);

        $summary = $this->summaryForQuery(clone $query);
        $perPage = max(1, min(100, (int) $request->input('per_page', 15)));
        $deductions = $query->orderByDesc('id')
            ->paginate($perPage)
            ->through(fn (Deduction $deduction): array => $this->formatDeduction($deduction));

        return $this->successResponse(
            array_merge($deductions->toArray(), $summary),
            'Deductions fetched successfully.'
        );
    }

    #[OA\Get(
        path: '/api/v1/deductions/{id}',
        summary: 'Get authenticated employee deduction details, recoveries, and history',
        security: [['sanctum' => []]],
        tags: ['Deductions'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Deduction details fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Deduction not found'),
        ]
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::query()->where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $deduction = Deduction::query()
            ->with([
                'deductionType:id,deduction_name,short_code',
                'recoveries',
                'histories.doneByUser:id,name',
            ])
            ->withSum('recoveries', 'recovered_amount')
            ->where('employee_id', $employee->id)
            ->find($id);

        if (! $deduction) {
            return $this->errorResponse('Deduction record not found.', 404);
        }

        return $this->successResponse(
            $this->formatDeduction($deduction, includeRelations: true),
            'Deduction details fetched successfully.'
        );
    }

    #[OA\Get(
        path: '/api/v1/hr/deductions',
        summary: 'List all employee deductions (HR & Finance)',
        security: [['sanctum' => []]],
        tags: ['Deductions'],
        parameters: [
            new OA\Parameter(name: 'employee_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'active', 'completed', 'cancelled'])),
            new OA\Parameter(name: 'deduction_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'HR deductions fetched successfully'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function hrIndex(Request $request): JsonResponse
    {
        $query = Deduction::query()
            ->with(['deductionType:id,deduction_name,short_code', 'employee.user:id,name'])
            ->withSum('recoveries', 'recovered_amount');

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->input('employee_id'));
        }

        $this->applyFilters($query, $request);

        $summary = $this->summaryForQuery(clone $query);
        $perPage = max(1, min(100, (int) $request->input('per_page', 15)));
        $deductions = $query->orderByDesc('id')
            ->paginate($perPage)
            ->through(fn (Deduction $deduction): array => $this->formatDeduction($deduction));

        return $this->successResponse(
            array_merge($deductions->toArray(), $summary),
            'HR deductions fetched successfully.'
        );
    }

    #[OA\Get(
        path: '/api/v1/hr/deductions/{id}',
        summary: 'Get any employee deduction details (HR & Finance)',
        security: [['sanctum' => []]],
        tags: ['Deductions'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Deduction details fetched successfully'),
            new OA\Response(response: 404, description: 'Deduction not found'),
        ]
    )]
    public function hrShow(int $id): JsonResponse
    {
        $deduction = Deduction::query()
            ->with([
                'deductionType:id,deduction_name,short_code',
                'employee.user:id,name',
                'recoveries',
                'histories.doneByUser:id,name',
            ])
            ->withSum('recoveries', 'recovered_amount')
            ->find($id);

        if (! $deduction) {
            return $this->errorResponse('Deduction record not found.', 404);
        }

        return $this->successResponse(
            $this->formatDeduction($deduction, includeRelations: true),
            'Deduction details fetched successfully.'
        );
    }

    #[OA\Post(
        path: '/api/v1/hr/deductions',
        summary: 'Create a new employee deduction (HR & Finance)',
        security: [['sanctum' => []]],
        tags: ['Deductions'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['deduction_type_id', 'employee_id', 'total_amount', 'currency', 'paid_back', 'status'],
                properties: [
                    new OA\Property(property: 'deduction_type_id', type: 'integer', example: 1),
                    new OA\Property(property: 'employee_id', type: 'integer', example: 5),
                    new OA\Property(property: 'total_amount', type: 'number', format: 'float', example: 1500),
                    new OA\Property(property: 'currency', type: 'string', example: 'AED'),
                    new OA\Property(property: 'paid_back', type: 'string', enum: ['installment', 'one_time'], example: 'installment'),
                    new OA\Property(property: 'deduction_start', type: 'string', format: 'date', example: '2026-12-01'),
                    new OA\Property(property: 'through_months', type: 'integer', example: 3),
                    new OA\Property(property: 'installment_amount', type: 'number', format: 'float', example: 500),
                    new OA\Property(property: 'remark', type: 'string', example: 'Salary advance recovery'),
                    new OA\Property(property: 'status', type: 'string', enum: ['pending', 'active', 'completed', 'cancelled'], example: 'active'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Deduction created successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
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
                'deduction_type_id' => ['required', 'integer', 'exists:deduction_types,id'],
                'employee_id' => ['required', 'integer', 'exists:salescrm.employees,id'],
                'total_amount' => ['required', 'numeric', 'min:0'],
                'currency' => ['required', 'string', 'size:3'],
                'paid_back' => ['required', 'in:installment,one_time'],
                'deduction_start' => ['nullable', 'date'],
                'through_months' => ['nullable', 'integer', 'min:1'],
                'installment_amount' => ['nullable', 'numeric', 'min:0'],
                'remark' => ['nullable', 'string'],
                'status' => ['required', 'in:pending,active,completed,cancelled'],
            ]);
        } catch (ValidationException $e) {
            return $this->errorResponse('Validation failed.', 422, $e->errors());
        }

        $deduction = DB::transaction(function () use ($validated, $user): Deduction {
            $year = date('Y');
            $prefix = "DED-{$year}-";
            $lastClaim = Deduction::query()->where('deduction_no', 'like', "{$prefix}%")->orderByDesc('id')->value('deduction_no');
            $nextSeq = 1;
            if ($lastClaim && preg_match('/DED-\d{4}-(\d+)/', $lastClaim, $matches)) {
                $nextSeq = (int) $matches[1] + 1;
            }

            $isOneTime = $validated['paid_back'] === 'one_time';
            $deduction = Deduction::create([
                ...$validated,
                'deduction_no' => $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT),
                'deduction_start' => $isOneTime ? null : ($validated['deduction_start'] ?? null),
                'through_months' => $isOneTime ? null : ($validated['through_months'] ?? null),
                'installment_amount' => $isOneTime ? 0 : ($validated['installment_amount'] ?? 0),
                'created_by' => $user->id,
            ]);

            DeductionHistory::create([
                'deduction_id' => $deduction->id,
                'status' => $deduction->status,
                'deducted_on' => $deduction->deduction_start?->toDateString() ?? now()->toDateString(),
                'done_by' => $user->id,
                'comment' => 'Deduction created via API.',
            ]);

            return $deduction;
        });

        $deduction->load(['deductionType:id,deduction_name,short_code', 'employee.user:id,name'])
            ->loadSum('recoveries', 'recovered_amount');

        return $this->successResponse($this->formatDeduction($deduction), 'Deduction created successfully.', 201);
    }

    #[OA\Patch(
        path: '/api/v1/hr/deductions/{id}',
        summary: 'Update an employee deduction (HR & Finance)',
        security: [['sanctum' => []]],
        tags: ['Deductions'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Deduction updated successfully'),
            new OA\Response(response: 404, description: 'Deduction not found'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function hrUpdate(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $deduction = Deduction::query()->find($id);
        if (! $deduction) {
            return $this->errorResponse('Deduction record not found.', 404);
        }

        try {
            $validated = $request->validate([
                'deduction_type_id' => ['sometimes', 'required', 'integer', 'exists:deduction_types,id'],
                'employee_id' => ['sometimes', 'required', 'integer', 'exists:salescrm.employees,id'],
                'total_amount' => ['sometimes', 'required', 'numeric', 'min:0'],
                'currency' => ['sometimes', 'required', 'string', 'size:3'],
                'paid_back' => ['sometimes', 'required', 'in:installment,one_time'],
                'deduction_start' => ['nullable', 'date'],
                'through_months' => ['nullable', 'integer', 'min:1'],
                'installment_amount' => ['nullable', 'numeric', 'min:0'],
                'remark' => ['nullable', 'string'],
                'status' => ['sometimes', 'required', 'in:pending,active,completed,cancelled'],
            ]);
        } catch (ValidationException $e) {
            return $this->errorResponse('Validation failed.', 422, $e->errors());
        }

        DB::transaction(function () use ($deduction, $validated, $user): void {
            $paidBack = $validated['paid_back'] ?? $deduction->paid_back;
            $isOneTime = $paidBack === 'one_time';
            $payload = $validated;
            if ($isOneTime) {
                $payload['deduction_start'] = null;
                $payload['through_months'] = null;
                $payload['installment_amount'] = 0;
            }

            $deduction->update($payload);

            DeductionHistory::create([
                'deduction_id' => $deduction->id,
                'status' => $deduction->status,
                'deducted_on' => $deduction->deduction_start?->toDateString() ?? now()->toDateString(),
                'done_by' => $user->id,
                'comment' => 'Deduction updated via API.',
            ]);
        });

        $deduction->load(['deductionType:id,deduction_name,short_code', 'employee.user:id,name'])
            ->loadSum('recoveries', 'recovered_amount');

        return $this->successResponse($this->formatDeduction($deduction), 'Deduction updated successfully.');
    }

    #[OA\Post(
        path: '/api/v1/hr/deductions/recover',
        summary: 'Apply deduction recovery from reward, benefits, or salary (HR & Finance)',
        security: [['sanctum' => []]],
        tags: ['Deductions'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['employee_id', 'source_type', 'source_ids', 'applications'],
                properties: [
                    new OA\Property(property: 'employee_id', type: 'integer', example: 5),
                    new OA\Property(property: 'source_type', type: 'string', enum: ['salary', 'reward', 'benefits'], example: 'reward'),
                    new OA\Property(property: 'source_ids', type: 'array', items: new OA\Items(type: 'integer'), example: [12]),
                    new OA\Property(
                        property: 'applications',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'deduction_id', type: 'integer', example: 3),
                                new OA\Property(property: 'amount', type: 'number', format: 'float', example: 250),
                            ]
                        )
                    ),
                    new OA\Property(property: 'remark', type: 'string', example: 'Recovered from November reward'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Deduction recovery applied successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function hrRecover(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        try {
            $validated = $request->validate([
                'employee_id' => ['required', 'integer', 'exists:salescrm.employees,id'],
                'source_type' => ['required', Rule::in(['salary', 'reward', 'benefits'])],
                'source_ids' => ['required', 'array', 'min:1'],
                'source_ids.*' => ['required', 'integer', 'distinct'],
                'applications' => ['required', 'array', 'min:1'],
                'applications.*.deduction_id' => ['required', 'integer', 'distinct'],
                'applications.*.amount' => ['required', 'numeric', 'min:0.01'],
                'remark' => ['nullable', 'string'],
            ]);
        } catch (ValidationException $e) {
            return $this->errorResponse('Validation failed.', 422, $e->errors());
        }

        try {
            DB::transaction(function () use ($validated, $user): void {
                $employee = Employee::query()->findOrFail($validated['employee_id']);
                $sourceAmounts = [];
                foreach ($validated['source_ids'] as $sourceId) {
                    $sourceId = (int) $sourceId;
                    $source = match ($validated['source_type']) {
                        'reward' => Reward::query()->where('submitted_by', $employee->id)->where('status', 'approved')->where('payment_status', '!=', 'paid')->findOrFail($sourceId),
                        'benefits' => BenefitRequest::query()->where('employee_id', $employee->id)->where('status', 'approved')->findOrFail($sourceId),
                        'salary' => MonthlySalary::query()->active()->where('employee_id', $employee->emp_num)->findOrFail($sourceId),
                    };

                    $baseAmount = match ($validated['source_type']) {
                        'reward' => (float) ($source->remaining_payable > 0 ? $source->remaining_payable : ($source->approval_amount > 0 ? $source->approval_amount : $source->amount)),
                        'benefits' => (float) $source->amount,
                        'salary' => (float) $source->net_salary,
                    };

                    if ($validated['source_type'] === 'reward') {
                        $sourceAmounts[$sourceId] = $baseAmount;
                    } else {
                        $alreadyRecovered = (float) DeductionRecovery::query()
                            ->where('recovery_source', $validated['source_type'])
                            ->where('source_id', $sourceId)
                            ->sum('recovered_amount');
                        $sourceAmounts[$sourceId] = max(0.0, $baseAmount - $alreadyRecovered);
                    }
                }

                $deductionIds = collect($validated['applications'])->pluck('deduction_id')->unique()->all();
                $deductions = Deduction::query()
                    ->withSum('recoveries', 'recovered_amount')
                    ->whereKey($deductionIds)
                    ->where('employee_id', $employee->id)
                    ->whereIn('status', ['pending', 'active'])
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($validated['applications'] as $application) {
                    $deduction = $deductions->get((int) $application['deduction_id']);
                    if ($deduction === null) {
                        throw ValidationException::withMessages([
                            'applications' => ['A deduction is invalid or does not belong to this employee.'],
                        ]);
                    }

                    $amount = (float) $application['amount'];
                    $recovered = (float) ($deduction->recoveries_sum_recovered_amount ?? 0);
                    $remaining = (float) $deduction->total_amount - $recovered;
                    if ($amount > $remaining) {
                        throw ValidationException::withMessages([
                            'applications' => ['A deduction application exceeds its remaining balance.'],
                        ]);
                    }

                    $remainingToAllocate = $amount;
                    foreach ($validated['source_ids'] as $sourceId) {
                        $sourceId = (int) $sourceId;
                        $available = $sourceAmounts[$sourceId];
                        $allocation = min($remainingToAllocate, $available);
                        if ($allocation <= 0) {
                            continue;
                        }

                        DeductionRecovery::create([
                            'deduction_id' => $deduction->id,
                            'recovery_source' => $validated['source_type'],
                            'source_id' => $sourceId,
                            'recovered_amount' => $allocation,
                            'currency' => $deduction->currency,
                            'recovered_on' => now()->toDateString(),
                            'remark' => $validated['remark'] ?? null,
                            'processed_by' => $user->id,
                        ]);

                        $sourceAmounts[$sourceId] -= $allocation;
                        $remainingToAllocate -= $allocation;

                        DeductionHistory::create([
                            'deduction_id' => $deduction->id,
                            'status' => $deduction->status,
                            'deducted_on' => $deduction->deduction_start?->toDateString() ?? now()->toDateString(),
                            'done_by' => $user->id,
                            'comment' => "Deduction applied to {$validated['source_type']} source #{$sourceId}.",
                        ]);
                    }

                    if ($remainingToAllocate > 0.005) {
                        throw ValidationException::withMessages([
                            'applications' => ['The selected sources do not have enough available amount.'],
                        ]);
                    }

                    $newRecovered = $recovered + $amount;
                    $status = $newRecovered >= (float) $deduction->total_amount ? 'completed' : 'active';
                    $deduction->update(['status' => $status]);
                }
            });
        } catch (ValidationException $e) {
            return $this->errorResponse('Validation failed.', 422, $e->errors());
        }

        return $this->successResponse(null, 'Deduction recovery applied successfully.');
    }

    /**
     * @param  Builder<Deduction>  $query
     */
    private function applyFilters(Builder $query, Request $request): void
    {
        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('deduction_type_id') && $request->input('deduction_type_id') !== 'all') {
            $query->where('deduction_type_id', (int) $request->input('deduction_type_id'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function (Builder $q) use ($search): void {
                $q->where('deduction_no', 'like', "%{$search}%")
                    ->orWhere('remark', 'like', "%{$search}%")
                    ->orWhereHas('deductionType', function (Builder $typeQ) use ($search): void {
                        $typeQ->where('deduction_name', 'like', "%{$search}%")
                            ->orWhere('short_code', 'like', "%{$search}%");
                    });
            });
        }
    }

    /**
     * @param  Builder<Deduction>  $query
     * @return array{total_deductions: float, total_recovered: float, balance_to_recover: float}
     */
    private function summaryForQuery(Builder $query): array
    {
        $rows = $query
            ->reorder()
            ->where('status', '!=', 'cancelled')
            ->withSum('recoveries', 'recovered_amount')
            ->get(['id', 'total_amount']);

        $totalDeductions = round((float) $rows->sum(fn (Deduction $d): float => (float) $d->total_amount), 2);
        $totalRecovered = round((float) $rows->sum(fn (Deduction $d): float => (float) ($d->recoveries_sum_recovered_amount ?? 0)), 2);

        return [
            'total_deductions' => $totalDeductions,
            'total_recovered' => $totalRecovered,
            'balance_to_recover' => max(0.0, round($totalDeductions - $totalRecovered, 2)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDeduction(Deduction $deduction, bool $includeRelations = false): array
    {
        $totalAmount = round((float) $deduction->total_amount, 2);
        $recoveredAmount = round((float) ($deduction->recoveries_sum_recovered_amount ?? 0), 2);

        $payload = [
            'id' => $deduction->id,
            'deduction_no' => $deduction->deduction_no,
            'deduction_type_id' => $deduction->deduction_type_id,
            'employee_id' => $deduction->employee_id,
            'total_amount' => $totalAmount,
            'recovered_amount' => $recoveredAmount,
            'balance_to_recover' => max(0.0, round($totalAmount - $recoveredAmount, 2)),
            'currency' => $deduction->currency,
            'paid_back' => $deduction->paid_back,
            'deduction_start' => $deduction->deduction_start?->toDateString(),
            'through_months' => $deduction->through_months,
            'installment_amount' => round((float) $deduction->installment_amount, 2),
            'remark' => $deduction->remark,
            'status' => $deduction->status,
            'created_at' => $deduction->created_at?->toISOString(),
            'deduction_type' => $deduction->deductionType,
        ];

        if ($deduction->relationLoaded('employee')) {
            $payload['employee'] = $deduction->employee;
        }

        if ($includeRelations) {
            $payload['recoveries'] = $deduction->recoveries;
            $payload['histories'] = $deduction->histories;
        }

        return $payload;
    }
}
