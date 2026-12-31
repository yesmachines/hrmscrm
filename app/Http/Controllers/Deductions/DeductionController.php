<?php

namespace App\Http\Controllers\Deductions;

use App\Http\Controllers\Controller;
use App\Models\BenefitRequest;
use App\Models\Deduction;
use App\Models\DeductionHistory;
use App\Models\DeductionRecovery;
use App\Models\DeductionType;
use App\Models\MonthlySalary;
use App\Models\Reward;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\DeductionBulkImportService;
use App\Support\Xlsx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DeductionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'in:10,25,50'],
            'status' => ['nullable', 'in:pending,active,completed,cancelled'],
        ]);
        $search = trim((string) $request->input('search', ''));
        $status = (string) ($validated['status'] ?? '');

        $deductions = Deduction::query()
            ->with(['deductionType:id,deduction_name,short_code', 'employee.user:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('currency', 'like', "%{$search}%")
                        ->orWhere('remark', 'like', "%{$search}%")
                        ->orWhereHas('deductionType', function ($query) use ($search): void {
                            $query->where('deduction_name', 'like', "%{$search}%")
                                ->orWhere('short_code', 'like', "%{$search}%");
                        })
                        ->orWhereHas('employee', function ($query) use ($search): void {
                            $query->where('emp_num', 'like', "%{$search}%")
                                ->orWhere('employee_code', 'like', "%{$search}%")
                                ->orWhereHas('user', function ($query) use ($search): void {
                                    $query->where('name', 'like', "%{$search}%");
                                });
                        });
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 10))
            ->withQueryString()
            ->through(fn (Deduction $deduction): array => [
                'id' => $deduction->id,
                'deduction_type' => $deduction->deductionType?->deduction_name,
                'deduction_type_code' => $deduction->deductionType?->short_code,
                'employee_name' => $deduction->employee?->user?->name,
                'employee_code' => $deduction->employee?->employee_code ?? $deduction->employee?->emp_num,
                'total_amount' => $deduction->total_amount,
                'currency' => $deduction->currency,
                'paid_back' => $deduction->paid_back,
                'deduction_start' => $deduction->deduction_start?->toDateString(),
                'through_months' => $deduction->through_months,
                'installment_amount' => $deduction->installment_amount,
                'status' => $deduction->status,
                'remark' => $deduction->remark,
            ]);

        return Inertia::render('deductions/index', [
            'deductions' => $deductions,
            'importResult' => fn () => $request->session()->get('deduction_import_result'),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'per_page' => (int) ($validated['per_page'] ?? 10),
            ],
        ]);
    }

    public function downloadTemplate(Request $request, DeductionBulkImportService $importService): HttpResponse
    {
        $format = strtolower((string) $request->query('format', 'excel'));

        if ($format === 'csv') {
            $csv = $importService->generateTemplateCsv();

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="deductions_bulk_import_template.csv"',
            ]);
        }

        $workbook = $importService->generateTemplateExcel();

        return response($workbook, 200, [
            'Content-Type' => Xlsx::MIME_TYPE,
            'Content-Disposition' => 'attachment; filename="deductions_bulk_import_template.xlsx"',
        ]);
    }

    public function bulkImport(Request $request, DeductionBulkImportService $importService): RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:5120'],
        ]);

        try {
            $file = $request->file('file');
            $result = strtolower($file->getClientOriginalExtension()) === 'xlsx'
                ? $importService->importExcel($file, $user)
                : $importService->importCsv($file, $user);

            if ($result['failed_count'] > 0) {
                $errorMsg = "Imported {$result['imported_count']} records, but {$result['failed_count']} failed. First error: ".($result['errors'][0]['error'] ?? 'Unknown error');

                return redirect()->route('deductions.index')->with([
                    'warning' => $errorMsg,
                    'deduction_import_result' => [
                        'importedCount' => $result['imported_count'],
                        'errors' => array_column($result['errors'], 'error'),
                    ],
                ]);
            }

            return redirect()->route('deductions.index')
                ->with('success', "Successfully imported all {$result['imported_count']} deductions.");
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('deductions.index')
                ->with('error', $e->getMessage())
                ->withErrors(['file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return redirect()->route('deductions.index')
                ->with('error', 'Bulk import failed: '.$e->getMessage());
        }
    }

    public function create(): Response
    {
        return Inertia::render('deductions/create', $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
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

        DB::transaction(function () use ($validated, $request): void {
            $deduction = Deduction::create([
                ...$this->normalizedPayload($validated),
                'created_by' => $request->user()->id,
            ]);

            $this->addHistory($deduction, (int) $request->user()->id, 'Deduction created.');
        });

        return to_route('deductions.index');
    }

    public function edit(Deduction $deduction): Response
    {
        return Inertia::render('deductions/edit', [
            'deduction' => [
                'id' => $deduction->id,
                'deduction_type_id' => $deduction->deduction_type_id,
                'employee_id' => $deduction->employee_id,
                'total_amount' => $deduction->total_amount,
                'currency' => $deduction->currency,
                'paid_back' => $deduction->paid_back,
                'deduction_start' => $deduction->deduction_start?->toDateString(),
                'through_months' => $deduction->through_months,
                'installment_amount' => $deduction->installment_amount,
                'remark' => $deduction->remark,
                'status' => $deduction->status,
            ],
            ...$this->formOptions(
                includeDeductionTypeId: (int) $deduction->deduction_type_id,
                includeEmployeeId: (int) $deduction->employee_id,
            ),
        ]);
    }

    public function update(Request $request, Deduction $deduction): RedirectResponse
    {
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

        DB::transaction(function () use ($validated, $request, $deduction): void {
            $deduction->update($this->normalizedPayload($validated));
            $this->addHistory($deduction, (int) $request->user()->id, 'Deduction updated.');
        });

        return to_route('deductions.index');
    }

    public function destroy(Deduction $deduction): RedirectResponse
    {
        DB::transaction(function () use ($deduction): void {
            $deduction->recoveries()->delete();
            $deduction->histories()->delete();
            $deduction->delete();
        });

        return to_route('deductions.index');
    }

    public function apply(Request $request): Response
    {
        $employeeId = $request->integer('employee_id');
        $employee = $employeeId > 0
            ? Employee::query()->with('user:id,name')->find($employeeId)
            : null;

        $employeeOptions = Employee::query()
            ->with('user:id,name')
            ->where('status', 1)
            ->orderBy('id')
            ->get(['id', 'user_id', 'emp_num', 'employee_code'])
            ->map(function (Employee $employee): array {
                $user = $employee->getRelation('user');

                return [
                    'id' => $employee->id,
                    'name' => $user instanceof SalesCrmUser ? $user->name : 'Employee',
                    'code' => $employee->employee_code ?? $employee->emp_num,
                ];
            })
            ->all();

        $deductions = [];
        $rewards = [];
        $benefits = [];
        $salaries = [];
        $totalDeductionAmount = 0;
        $outstandingDeductionAmount = 0;
        $sourceTotals = ['reward' => 0, 'benefits' => 0, 'salary' => 0];

        if ($employee !== null) {
            $deductionRows = Deduction::query()
                ->with('deductionType:id,deduction_name')
                ->withSum('recoveries', 'recovered_amount')
                ->where('employee_id', $employee->id)
                ->whereIn('status', ['pending', 'active'])
                ->orderByDesc('id')
                ->get();

            $deductions = $deductionRows->map(fn (Deduction $deduction): array => [
                'id' => $deduction->id,
                'deduction_type' => $deduction->deductionType?->deduction_name,
                'total_amount' => (float) $deduction->total_amount,
                'remaining_amount' => max(0, (float) $deduction->total_amount - (float) ($deduction->recoveries_sum_recovered_amount ?? 0)),
                'currency' => $deduction->currency,
                'paid_back' => $deduction->paid_back,
                'installment_amount' => (float) $deduction->installment_amount,
                'status' => $deduction->status,
            ])->all();

            $totalDeductionAmount = $deductionRows->sum(fn (Deduction $deduction): float => (float) $deduction->total_amount);
            $outstandingDeductionAmount = $deductionRows->sum(fn (Deduction $deduction): float => max(0, (float) $deduction->total_amount - (float) ($deduction->recoveries_sum_recovered_amount ?? 0)));

            $rewardRows = Reward::query()
                ->where('submitted_by', $employee->id)
                ->where('status', 'approved')
                ->where('payment_status', '!=', 'paid')
                ->orderByDesc('id')
                ->get(['id', 'claim_no', 'amount', 'approval_amount', 'remaining_payable', 'currency']);

            $rewards = $rewardRows->map(fn (Reward $reward): array => [
                'id' => $reward->id,
                'label' => $reward->claim_no,
                'amount' => $this->rewardSourceAmount($reward),
                'currency' => $reward->currency,
            ])->all();

            $sourceTotals['reward'] = $rewardRows->sum(fn (Reward $reward): float => $this->rewardSourceAmount($reward));

            $benefitRows = BenefitRequest::query()
                ->where('employee_id', $employee->id)
                ->where('status', 'approved')
                ->orderByDesc('id')
                ->get(['id', 'request_no', 'amount', 'currency']);

            $benefits = $benefitRows->map(fn (BenefitRequest $benefit): array => [
                'id' => $benefit->id,
                'label' => $benefit->request_no,
                'amount' => (float) $benefit->amount,
                'currency' => $benefit->currency,
            ])->all();
            $sourceTotals['benefits'] = $benefitRows->sum(fn (BenefitRequest $benefit): float => (float) $benefit->amount);

            $salaryRows = MonthlySalary::query()
                ->active()
                ->where('employee_id', $employee->emp_num)
                ->orderByDesc('salary_month')
                ->get(['id', 'salary_month', 'net_salary', 'currency']);

            $salaries = $salaryRows->map(fn (MonthlySalary $salary): array => [
                'id' => $salary->id,
                'label' => $salary->salary_month->format('F Y'),
                'amount' => (float) $salary->gross_salary,
                'currency' => $salary->currency,
            ])->all();

            $sourceTotals['salary'] = $salaryRows->sum(fn (MonthlySalary $salary): float => (float) $salary->gross_salary);
        }

        return Inertia::render('deductions/apply', [
            'employeeOptions' => $employeeOptions,
            'selectedEmployeeId' => $employee?->id,
            'deductions' => $deductions,
            'totalDeductionAmount' => $totalDeductionAmount,
            'outstandingDeductionAmount' => $outstandingDeductionAmount,
            'sources' => [
                'reward' => $rewards,
                'benefits' => $benefits,
                'salary' => $salaries,
            ],
            'sourceTotals' => $sourceTotals,
        ]);
    }

    public function storeRecovery(Request $request): RedirectResponse
    {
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

        DB::transaction(function () use ($validated, $request): void {
            $employee = Employee::query()->findOrFail($validated['employee_id']);
            $sourceAmounts = [];
            foreach ($validated['source_ids'] as $sourceId) {
                $source = $this->sourceForEmployee($validated['source_type'], (int) $sourceId, $employee);
                $sourceAmounts[(int) $sourceId] = $this->sourceAvailableAmount(
                    $source,
                    $validated['source_type'],
                    (int) $sourceId,
                );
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
                        'processed_by' => $request->user()->id,
                    ]);

                    $sourceAmounts[$sourceId] -= $allocation;
                    $remainingToAllocate -= $allocation;
                    $this->addHistory($deduction, (int) $request->user()->id, "Deduction applied to {$validated['source_type']} source #{$sourceId}.");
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

        return to_route('deductions.apply', ['employee_id' => $validated['employee_id']]);
    }

    private function rewardSourceAmount(Reward $reward): float
    {
        $remaining = (float) $reward->remaining_payable;
        if ($remaining > 0 && array_in($reward->payment_status, ['OTP', 'OTPAD'])) {
            return $remaining;
        }

        return (float) ($reward->approval_amount > 0 ? $reward->approval_amount : $reward->amount);
    }

    private function sourceForEmployee(string $sourceType, int $sourceId, Employee $employee): Reward|BenefitRequest|MonthlySalary
    {
        return match ($sourceType) {
            'reward' => Reward::query()->where('submitted_by', $employee->id)->where('status', 'approved')->where('payment_status', '!=', 'paid')->findOrFail($sourceId),
            'benefits' => BenefitRequest::query()->where('employee_id', $employee->id)->where('status', 'approved')->findOrFail($sourceId),
            'salary' => MonthlySalary::query()->active()->where('employee_id', $employee->id)->findOrFail($sourceId),
        };
    }

    private function sourceAmount(Reward|BenefitRequest|MonthlySalary $source, string $sourceType): float
    {
        return match ($sourceType) {
            'reward' => $this->rewardSourceAmount($source instanceof Reward ? $source : throw new \InvalidArgumentException),
            'benefits' => (float) ($source instanceof BenefitRequest ? $source->amount : throw new \InvalidArgumentException),
            'salary' => (float) ($source instanceof MonthlySalary ? $source->net_salary : throw new \InvalidArgumentException),
        };
    }

    private function sourceAvailableAmount(
        Reward|BenefitRequest|MonthlySalary $source,
        string $sourceType,
        int $sourceId,
    ): float {
        $amount = $this->sourceAmount($source, $sourceType);
        if ($sourceType === 'reward') {
            return $amount;
        }

        $alreadyRecovered = (float) DeductionRecovery::query()
            ->where('recovery_source', $sourceType)
            ->where('source_id', $sourceId)
            ->sum('recovered_amount');

        return max(0, $amount - $alreadyRecovered);
    }

    /**
     * @return array{deductionTypes: array<int, array{id: int, name: string, code: string|null}>, employees: array<int, array{id: int, name: string, code: string|null}>}
     */
    private function formOptions(?int $includeDeductionTypeId = null, ?int $includeEmployeeId = null): array
    {
        $deductionTypes = DeductionType::query()
            ->where(function ($query) use ($includeDeductionTypeId): void {
                $query->where('status', 1);
                if ($includeDeductionTypeId !== null) {
                    $query->orWhere('id', $includeDeductionTypeId);
                }
            })
            ->orderBy('deduction_name')
            ->get(['id', 'deduction_name', 'short_code'])
            ->map(fn (DeductionType $type): array => [
                'id' => $type->id,
                'name' => $type->deduction_name,
                'code' => $type->short_code,
            ])
            ->all();

        $employees = Employee::query()
            ->with('user:id,name')
            ->where(function ($query) use ($includeEmployeeId): void {
                $query->where('status', 1);
                if ($includeEmployeeId !== null) {
                    $query->orWhere('id', $includeEmployeeId);
                }
            })
            ->orderBy('id')
            ->get(['id', 'user_id', 'emp_num', 'employee_code'])
            ->map(function (Employee $employee): array {
                $user = $employee->getRelation('user');

                return [
                    'id' => $employee->id,
                    'name' => $user instanceof SalesCrmUser ? $user->name : 'Employee',
                    'code' => $employee->employee_code ?? $employee->emp_num,
                ];
            })
            ->all();

        return [
            'deductionTypes' => $deductionTypes,
            'employees' => $employees,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalizedPayload(array $validated): array
    {
        $isOneTime = $validated['paid_back'] === 'one_time';
        $payload = [
            ...$validated,
            'deduction_start' => $isOneTime ? null : ($validated['deduction_start'] ?: null),
            'through_months' => $isOneTime ? null : ($validated['through_months'] ?: null),
            'installment_amount' => $isOneTime
                ? 0
                : (is_numeric($validated['installment_amount'] ?? null)
                    ? $validated['installment_amount']
                    : 0),
        ];

        // Generate a deduction number only when creating a deduction.
        if (request()->route()?->getName() === 'deductions.store') {
            $year = date('Y');
            $prefix = "DED-{$year}-";
            $lastClaim = Deduction::where('deduction_no', 'like', "{$prefix}%")->orderByDesc('id')->value('deduction_no');
            $nextSeq = 1;
            if ($lastClaim && preg_match('/DED-\d{4}-(\d+)/', $lastClaim, $matches)) {
                $nextSeq = (int) $matches[1] + 1;
            }
            $payload['deduction_no'] = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        }

        return $payload;
    }

    private function addHistory(Deduction $deduction, int $doneBy, string $comment): void
    {
        DeductionHistory::create([
            'deduction_id' => $deduction->id,
            'status' => $deduction->status,
            'deducted_on' => $deduction->deduction_start?->toDateString() ?? now()->toDateString(),
            'done_by' => $doneBy,
            'comment' => $comment,
        ]);
    }
}
