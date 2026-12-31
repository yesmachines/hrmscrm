<?php

namespace App\Http\Controllers\Deductions;

use App\Http\Controllers\Controller;
use App\Models\BenefitRequest;
use App\Models\Deduction;
use App\Models\DeductionHistory;
use App\Models\DeductionRecovery;
use App\Models\DeductionType;
use App\Models\BenefitApprovalStatus;
use App\Models\MonthlySalary;
use App\Models\MonthlySalaryHistory;
use App\Models\Reward;
use App\Models\RewardApprovalStatus;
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
            $currentMonthStart = now()->startOfMonth()->toDateString();
            $currentMonthEnd = now()->endOfMonth()->toDateString();
            $deductionRows = Deduction::query()
                ->with('deductionType:id,deduction_name')
                ->withSum('recoveries', 'recovered_amount')
                ->withSum([
                    'recoveries as current_month_recovered_amount' => fn ($query) => $query
                        ->whereBetween('recovered_on', [$currentMonthStart, $currentMonthEnd]),
                ], 'recovered_amount')
                ->where('employee_id', $employee->id)
                ->whereIn('status', ['pending', 'active'])
                ->orderByDesc('id')
                ->get();

            $deductions = $deductionRows
                ->map(function (Deduction $deduction): ?array {
                    $totalRecovered = (float) ($deduction->recoveries_sum_recovered_amount ?? 0);
                    $remainingAmount = max(0, (float) $deduction->total_amount - $totalRecovered);
                    $currentMonthRecovered = (float) ($deduction->current_month_recovered_amount ?? 0);
                    $installmentAmount = (float) $deduction->installment_amount;
                    $applyAmount = $deduction->paid_back === 'installment'
                        ? min(max(0, $installmentAmount - $currentMonthRecovered), $remainingAmount)
                        : $remainingAmount;

                    if ($remainingAmount <= 0 || $applyAmount <= 0) {
                        return null;
                    }

                    if ($deduction->paid_back === 'installment' && $currentMonthRecovered >= $installmentAmount) {
                        return null;
                    }

                    return [
                        'id' => $deduction->id,
                        'deduction_type' => $deduction->deductionType?->deduction_name,
                        'total_amount' => (float) $deduction->total_amount,
                        'remaining_amount' => $remainingAmount,
                        'apply_amount' => $applyAmount,
                        'currency' => $deduction->currency,
                        'paid_back' => $deduction->paid_back,
                        'installment_amount' => $installmentAmount,
                        'status' => $deduction->status,
                    ];
                })
                ->filter()
                ->values()
                ->all();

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
                ->get(['id', 'request_no', 'amount', 'net_amount', 'currency']);

            $benefits = $benefitRows->map(fn (BenefitRequest $benefit): array => [
                'id' => $benefit->id,
                'label' => $benefit->request_no,
                'amount' => $this->benefitSourceAmount($benefit),
                'currency' => $benefit->currency,
            ])->all();

            $sourceTotals['benefits'] = $benefitRows->sum(fn (BenefitRequest $benefit): float => $this->benefitSourceAmount($benefit));

            $salaryRows = MonthlySalary::query()
                ->active()
                ->where('employee_id', $employee->id)
                ->orderByDesc('salary_month')
                ->get(['id', 'salary_month', 'gross_salary','net_salary', 'currency']);


            $salaries = $salaryRows->map(fn (MonthlySalary $salary): array => [
                'id' => $salary->id,
                'label' => $salary->salary_month->format('F Y'),
                'amount' => $this->salarySourceAmount($salary),
                'currency' => $salary->currency,
            ])->all();

          

            $sourceTotals['salary'] = $salaryRows->sum(fn (MonthlySalary $salary): float => $this->salarySourceAmount($salary));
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
                ->withSum([
                    'recoveries as current_month_recovered_amount' => fn ($query) => $query
                        ->whereBetween('recovered_on', [
                            now()->startOfMonth()->toDateString(),
                            now()->endOfMonth()->toDateString(),
                        ]),
                ], 'recovered_amount')
                ->whereKey($deductionIds)
                ->where('employee_id', $employee->id)
                ->whereIn('status', ['pending', 'active'])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $sourceCurrencies = collect($validated['source_ids'])
                ->map(fn ($sourceId): string => (string) $this->sourceForEmployee(
                    $validated['source_type'],
                    (int) $sourceId,
                    $employee,
                )->currency)
                ->unique()
                ->values();

            if ($sourceCurrencies->count() !== 1) {
                throw ValidationException::withMessages([
                    'source_ids' => ['The selected sources must use the same currency.'],
                ]);
            }

            foreach ($validated['applications'] as $application) {
                $deduction = $deductions->get((int) $application['deduction_id']);
                if ($deduction === null) {
                    throw ValidationException::withMessages([
                        'applications' => ['A deduction is invalid or does not belong to this employee.'],
                    ]);
                }

                if ((string) $deduction->currency !== $sourceCurrencies->first()) {
                    throw ValidationException::withMessages([
                        'applications' => ['A deduction currency must match the selected source currency.'],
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

                $amountToApply = $amount;
                if ($deduction->paid_back === 'installment') {
                    $currentMonthRecovered = (float) ($deduction->current_month_recovered_amount ?? 0);
                    $currentMonthBalance = max(0, (float) $deduction->installment_amount - $currentMonthRecovered);
                    $amountToApply = min($amount, $currentMonthBalance);
                }

                if ($amountToApply <= 0.005) {
                    continue;
                }

                $remainingToAllocate = $amountToApply;
                foreach ($validated['source_ids'] as $sourceId) {
                    $sourceId = (int) $sourceId;
                    $available = $sourceAmounts[$sourceId];
                    if ($available <= 0) {
                        continue;
                    }
                    //The min() statement is not selecting the source with the minimum amount.
                    // It is calculating how much to allocate from the current source.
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

                    $this->applyRecoveryToSource(
                        $validated['source_type'],
                        $sourceId,
                        $allocation,
                        $employee,
                        (int) $deduction->id,
                        (int) $request->user()->id,
                        (string) $request->user()->name,
                    );

                    $sourceAmounts[$sourceId] -= $allocation;
                    $remainingToAllocate -= $allocation;
                    
                    $this->addHistory($deduction, (int) $request->user()->id, "Deduction applied to {$validated['source_type']} source #{$sourceId}.");
                }

                $allocatedAmount = $amountToApply - $remainingToAllocate;
                if ($allocatedAmount <= 0.005) {
                    continue;
                }

                $newRecovered = $recovered + $allocatedAmount;
                $status = $newRecovered >= (float) $deduction->total_amount ? 'completed' : 'active';
                $deduction->update(['status' => $status]);
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Deductions applied successfully.',
        ]);

        return to_route('deductions.apply', ['employee_id' => $validated['employee_id']]);
    }

    private function rewardSourceAmount(Reward $reward): float
    {
        $remaining = (float) $reward->remaining_payable;
        if ($remaining > 0 && in_array((string) $reward->payment_status, ['OTP', 'OTPAD'], true)) {
            return $remaining;
        }

        return (float) ($reward->approval_amount > 0 ? $reward->approval_amount : 0);
    }

    private function benefitSourceAmount(BenefitRequest $benefitRequest): float
    {
        
        $net_amount = (float) $benefitRequest->net_amount;
        if ($net_amount > 0) {
            return $net_amount;
        }

        return (float)  $benefitRequest->amount > 0 ? $benefitRequest->amount : 0;    
    }

    private function salarySourceAmount(MonthlySalary $monthlySalary): float
    {
      
        $net_salary = (float) $monthlySalary->net_salary;
        if ($net_salary > 0) {
            return $net_salary;
        }
        return (float) $monthlySalary->gross_salary > 0 ? $monthlySalary->gross_salary : 0;        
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
            'reward' => $this->rewardSourceAmount($source instanceof Reward ? $source : throw new \InvalidArgumentException()),// approved amount of the reward claim or remaining payable amount (OTP) if the reward is partially paid
            'benefits' => $this->benefitSourceAmount($source instanceof BenefitRequest ? $source : throw new \InvalidArgumentException()),// actual amount of the benefit request
            'salary' => $this->salarySourceAmount($source instanceof MonthlySalary ? $source : throw new \InvalidArgumentException()),// gross salary of the monthly salary
        };
    }

    private function sourceAvailableAmount(
        Reward|BenefitRequest|MonthlySalary $source,
        string $sourceType,
        int $sourceId,
    ): float {
        return $this->sourceAmount($source, $sourceType);
    }

    private function applyRecoveryToSource(
        string $sourceType,
        int $sourceId,
        float $allocation,
        Employee $employee,
        int $deductionId,
        int $actorId,
        string $actorName,
    ): void {
        $source = $this->sourceForEmployee($sourceType, $sourceId, $employee);
        $comment = "Deduction #{$deductionId} applied: ".number_format($allocation, 2).' '.$source->currency.'.';

        if ($source instanceof MonthlySalary) {
            $oldValues = $source->only(['gross_salary', 'net_salary', 'status']);
            $netSalary = (float) $source->net_salary;
            if ($netSalary > 0) {
                $newNetSalary = max(0, $netSalary - $allocation);
                $source->forceFill([
                    'net_salary' => $newNetSalary,
                    'status' => $newNetSalary <= 0 ? 1 : $source->status,
                ])->save();
            } else {
                $grossSalary = (float) $source->gross_salary;
                $source->forceFill([
                    'net_salary' => max(0, $grossSalary - $allocation),
                    'status' => 1,
                ])->save();
            }

            $newValues = $source->only(['gross_salary', 'net_salary', 'status']);
            MonthlySalaryHistory::query()->create([
                'monthly_salary_id' => $source->id,
                'employee_id' => $employee->emp_num,
                'actor_id' => $actorId,
                'actor_name' => $actorName,
                'action' => 'deduction_applied',
                'old_values' => $oldValues,
                'new_values' => $newValues,
            ]);

            return;
        }

        if ($source instanceof BenefitRequest) {
            $netAmount = (float) $source->net_amount;
            $historyAmount = 0.0;
            if ($netAmount > 0) {
                $newNetAmount = max(0, $netAmount - $allocation);
                $source->forceFill([
                    'net_amount' => $newNetAmount,
                    'status' => $newNetAmount <= 0 ? 'paid' : $source->status,
                ])->save();
                $historyAmount = $newNetAmount;
            } else {
                $amount = (float) $source->amount;
                $newAmount = max(0, $amount - $allocation);
                $source->forceFill([
                    'net_amount' => $newAmount,
                    'status' => $newAmount <= 0 ? 'paid' : $source->status,
                ])->save();
                $historyAmount = $newAmount;
            }

            (new BenefitApprovalStatus)->forceFill([
                'benefit_request_id' => $source->id,
                'done_by' => $actorId,
                'done_on' => now(),
                'comments' => $comment,
                'status' => $source->status,
                'amount' => $historyAmount,
                'currency' => $source->currency,
            ])->save();

            return;
        }

        $remainingPayable = (float) $source->remaining_payable;
        $totalDeduction = (float) $source->total_deduction;
        if ($remainingPayable > 0) {
            $newRemainingPayable = max(0, $remainingPayable - $allocation);
            $source->forceFill([
                'remaining_payable' => $newRemainingPayable,
                'total_deduction' => $totalDeduction + $allocation,
                'payment_status' => $newRemainingPayable <= 0 ? 'paid' : 'OTPAD'
            ])->save();

            (new RewardApprovalStatus)->forceFill([
                'reward_id' => $source->id,
                'done_by' => $actorId,
                'done_on' => now(),
                'comments' => $comment,
                'status' => $source->status,
                'amount' => $source->approval_amount,
                'currency' => $source->currency,
                'payment_status' => $source->payment_status,
            ])->save();

            return;
        }

        $approvalAmount = (float) $source->approval_amount;
        $new_remains =  max(0, $approvalAmount - $allocation);
        $source->forceFill([
            'remaining_payable' => $new_remains,
            'total_deduction' => $totalDeduction + $allocation,
            'payment_status' =>  $new_remains <= 0 ? 'paid' : 'OTPAD'
        ])->save();

        (new RewardApprovalStatus)->forceFill([
            'reward_id' => $source->id,
            'done_by' => $actorId,
            'done_on' => now(),
            'comments' => $comment,
            'status' => $source->status,
            'amount' => $source->approval_amount,
            'currency' => $source->currency,
            'payment_status' => $source->payment_status,
        ])->save();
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
