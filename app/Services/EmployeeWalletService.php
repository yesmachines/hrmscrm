<?php

namespace App\Services;

use App\Models\BenefitRequest;
use App\Models\Deduction;
use App\Models\MonthlySalary;
use App\Models\Reward;
use App\Models\SalesCrm\Employee;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EmployeeWalletService
{
    /**
     * Resolve the configured inclusive cutoff month (YYYY-MM).
     */
    public function cutoffMonth(?string $override = null): string
    {
        $configured = $override ?: (string) config('params.wallet.cutoff_month', '2026-11');

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $configured) === 1) {
            return $configured;
        }

        return '2026-11';
    }

    /**
     * Calculate wallet summary (Salary, Rewards, Benefits, and Net Average Earning per Month)
     * for a single employee up to the configured cutoff month.
     *
     * @return array{
     *     currency: string,
     *     cutoff_month: string,
     *     cutoff_label: string,
     *     completed_months: int,
     *     salary: array{
     *         total_amount: float,
     *         latest_net_salary: float,
     *         months_count: int
     *     },
     *     rewards: array{
     *         main_amount: float,
     *         sub_amount: float,
     *         claim_count: int
     *     },
     *     benefits: array{
     *         main_amount: float,
     *         sub_amount: float,
     *         claim_count: int
     *     },
     *     net_average_earning: array{
     *         combined_total: float,
     *         per_month: float,
     *         completed_months: int,
     *         cutoff_label: string
     *     }
     * }
     */
    public function summaryForEmployee(Employee $employee, ?string $cutoffMonth = null): array
    {
        $resolvedCutoff = $this->cutoffMonth($cutoffMonth);
        $cutoffStart = Carbon::createFromFormat('Y-m', $resolvedCutoff)->startOfMonth();
        $cutoffEnd = $cutoffStart->copy()->endOfMonth();
        $yearStart = $cutoffStart->copy()->startOfYear();
        $completedMonths = $this->completedMonthsForEmployee($employee, $cutoffStart);
        $cutoffLabel = 'Till '.$cutoffStart->format('M-Y');

        // 1. Salary (active = Approved/Paid; gross_salary is EncryptedDecimal so sum in PHP)
        $salaries = MonthlySalary::query()
            ->active()
            ->whereRaw('LOWER(employee_id) = ?', [mb_strtolower(trim((string) $employee->emp_num))])
            ->whereBetween('salary_month', [$yearStart->toDateString(), $cutoffEnd->toDateString()])
            ->orderByDesc('salary_month')
            ->get(['id', 'gross_salary', 'currency', 'salary_month']);

        $salaryTotal = round((float) $salaries->sum(fn (MonthlySalary $s): float => (float) $s->gross_salary), 2);
        $latestNetSalary = $salaries->isNotEmpty() ? round((float) $salaries->first()->gross_salary, 2) : 0.0;
        $currentMonthSalary = $salaries->first(fn (MonthlySalary $s): bool => $s->salary_month?->format('Y-m') === $resolvedCutoff);
        $currentMonthGrossSalary = $currentMonthSalary ? round((float) $currentMonthSalary->gross_salary, 2) : 0.0;

        // 2. Rewards (Approved + Paid for main_amount, OTP/OTPAD remaining payable for sub_amount)
        $rewardStats = Reward::query()
            ->where('submitted_by', $employee->id)
            ->where('status', 'approved')
            ->whereBetween('submitted_date', [$yearStart, $cutoffEnd])
            ->selectRaw('payment_status, COALESCE(SUM(CASE WHEN approval_amount > 0 THEN approval_amount ELSE amount END), 0) as total_amount, COALESCE(SUM(CASE WHEN remaining_payable > 0 THEN remaining_payable WHEN approval_amount > 0 THEN approval_amount ELSE amount END), 0) as unpaid_amount, COUNT(*) as total_count')
            ->groupBy('payment_status')
            ->get();

        $rewardsPaidTotal = round((float) ($rewardStats->firstWhere('payment_status', 'paid')->total_amount ?? 0), 2);
        $rewardsPaidCount = (int) ($rewardStats->firstWhere('payment_status', 'paid')->total_count ?? 0);
        $rewardsUnpaidRows = $rewardStats->where('payment_status', '!=', 'paid');
        $rewardsApprovedTotal = round((float) $rewardsUnpaidRows->sum('unpaid_amount'), 2);
        $rewardsApprovedCount = (int) $rewardsUnpaidRows->sum('total_count');
        $rewardsTotal = round((float) $rewardStats->sum('total_amount'), 2);
        $rewardsCount = $rewardsApprovedCount + $rewardsPaidCount;

        // 3. Benefits (Approved + Paid for main_amount, Approved only for sub_amount)
        $benefitStats = BenefitRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['approved', 'paid'])
            ->whereBetween('request_date', [$yearStart->toDateString(), $cutoffEnd->toDateString()])
            ->selectRaw('status, COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as total_count')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $benefitsApprovedTotal = round((float) ($benefitStats->get('approved')->total_amount ?? 0), 2);
        $benefitsApprovedCount = (int) ($benefitStats->get('approved')->total_count ?? 0);
        $benefitsPaidTotal = round((float) ($benefitStats->get('paid')->total_amount ?? 0), 2);
        $benefitsPaidCount = (int) ($benefitStats->get('paid')->total_count ?? 0);
        $benefitsTotal = round($benefitsApprovedTotal + $benefitsPaidTotal, 2);
        $benefitsCount = $benefitsApprovedCount + $benefitsPaidCount;

        $combinedTotal = round($salaryTotal + $rewardsTotal, 2);
        $combinedTotalWithBenefits = round($salaryTotal + $rewardsTotal + $benefitsTotal, 2);
        $salaryPerMonth = $completedMonths > 0 ? round($salaryTotal / $completedMonths, 2) : 0.0;
        $perMonth = $completedMonths > 0 ? round($combinedTotal / $completedMonths, 2) : 0.0;
        $perMonthWithBenefits = $completedMonths > 0 ? round($combinedTotalWithBenefits / $completedMonths, 2) : 0.0;

        $currency = $salaries->first()?->currency
            ?? config('params.salary.default_currency', 'AED');

        // 4. Deductions (total deductions & balance amount to recover)
        $employeeDeductions = Deduction::query()
            ->where('employee_id', $employee->id)
            ->where('status', '!=', 'cancelled')
            ->withSum('recoveries', 'recovered_amount')
            ->get(['id', 'total_amount']);

        $deductionsTotal = round((float) $employeeDeductions->sum(fn (Deduction $d): float => (float) $d->total_amount), 2);
        $deductionsRecovered = round((float) $employeeDeductions->sum(fn (Deduction $d): float => (float) ($d->recoveries_sum_recovered_amount ?? 0)), 2);
        $deductionsBalance = max(0.0, round($deductionsTotal - $deductionsRecovered, 2));

        return [
            'currency' => (string) $currency,
            'cutoff_month' => $resolvedCutoff,
            'cutoff_label' => $cutoffLabel,
            'completed_months' => $completedMonths,
            'salary' => [
                'total_amount' => $salaryTotal,
                'per_month' => $salaryPerMonth,
                'latest_net_salary' => $latestNetSalary,
                'current_month_gross_salary' => $currentMonthGrossSalary,
                'months_count' => $salaries->count(),
            ],
            'rewards' => [
                'main_amount' => $rewardsTotal,
                'sub_amount' => $rewardsApprovedTotal,
                'claim_count' => $rewardsCount,
            ],
            'benefits' => [
                'main_amount' => $benefitsTotal,
                'sub_amount' => $benefitsApprovedTotal,
                'claim_count' => $benefitsCount,
            ],
            'deductions' => [
                'total_amount' => $deductionsTotal,
                'recovered_amount' => $deductionsRecovered,
                'balance_to_recover' => $deductionsBalance,
                'deduction_count' => $employeeDeductions->count(),
            ],
            'net_average_earning' => [
                'combined_total' => $combinedTotal,
                'combined_total_with_benefits' => $combinedTotalWithBenefits,
                'per_month' => $perMonth,
                'per_month_with_benefits' => $perMonthWithBenefits,
                'completed_months' => $completedMonths,
                'cutoff_label' => $cutoffLabel,
            ],
        ];
    }

    /**
     * Batch-compute wallet summaries for a collection of employees (for CRM listing).
     *
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, array<string, mixed>>
     */
    public function summaryForEmployees(Collection $employees, ?string $cutoffMonth = null): Collection
    {
        if ($employees->isEmpty()) {
            return collect();
        }

        $resolvedCutoff = $this->cutoffMonth($cutoffMonth);
        $cutoffStart = Carbon::createFromFormat('Y-m', $resolvedCutoff)->startOfMonth();
        $cutoffEnd = $cutoffStart->copy()->endOfMonth();
        $yearStart = $cutoffStart->copy()->startOfYear();
        $cutoffLabel = 'Till '.$cutoffStart->format('M-Y');

        $employeeIds = $employees->pluck('id')->all();
        $empNumsLower = $employees
            ->pluck('emp_num')
            ->filter()
            ->map(fn (string $code): string => mb_strtolower(trim($code)))
            ->unique()
            ->values()
            ->all();

        $salariesByCode = MonthlySalary::query()
            ->active()
            ->whereIn(DB::raw('LOWER(employee_id)'), $empNumsLower)
            ->whereBetween('salary_month', [$yearStart->toDateString(), $cutoffEnd->toDateString()])
            ->orderByDesc('salary_month')
            ->get(['employee_id', 'gross_salary', 'currency', 'salary_month'])
            ->groupBy(fn (MonthlySalary $s): string => mb_strtolower(trim((string) $s->employee_id)));

        $rewardsByEmp = Reward::query()
            ->whereIn('submitted_by', $employeeIds)
            ->where('status', 'approved')
            ->whereBetween('submitted_date', [$yearStart, $cutoffEnd])
            ->selectRaw('submitted_by, SUM(CASE WHEN approval_amount > 0 THEN approval_amount ELSE amount END) as total_amount, COUNT(*) as total_count')
            ->groupBy('submitted_by')
            ->get()
            ->keyBy('submitted_by');

        $benefitsByEmp = BenefitRequest::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('status', ['approved', 'paid'])
            ->whereBetween('request_date', [$yearStart->toDateString(), $cutoffEnd->toDateString()])
            ->selectRaw('employee_id, SUM(amount) as total_amount, COUNT(*) as total_count')
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        return $employees->map(function (Employee $employee) use (
            $salariesByCode,
            $rewardsByEmp,
            $benefitsByEmp,
            $resolvedCutoff,
            $cutoffLabel,
            $cutoffStart,
        ): array {
            $completedMonths = $this->completedMonthsForEmployee($employee, $cutoffStart);
            $codeKey = mb_strtolower(trim((string) $employee->emp_num));
            $empSalaries = $salariesByCode->get($codeKey, collect());
            $salaryTotal = round((float) $empSalaries->sum(fn (MonthlySalary $s): float => (float) $s->gross_salary), 2);
            $latestSalary = $empSalaries->isNotEmpty() ? round((float) $empSalaries->first()->gross_salary, 2) : 0.0;

            $rewardRow = $rewardsByEmp->get($employee->id);
            $rewardsTotal = round((float) ($rewardRow->total_amount ?? 0), 2);
            $rewardsCount = (int) ($rewardRow->total_count ?? 0);

            $benefitRow = $benefitsByEmp->get($employee->id);
            $benefitsTotal = round((float) ($benefitRow->total_amount ?? 0), 2);
            $benefitsCount = (int) ($benefitRow->total_count ?? 0);

            $combinedTotal = round($salaryTotal + $rewardsTotal, 2);
            $combinedTotalWithBenefits = round($salaryTotal + $rewardsTotal + $benefitsTotal, 2);
            $perMonth = $completedMonths > 0 ? round($combinedTotal / $completedMonths, 2) : 0.0;
            $perMonthWithBenefits = $completedMonths > 0 ? round($combinedTotalWithBenefits / $completedMonths, 2) : 0.0;

            return [
                'employee_id' => $employee->id,
                'emp_num' => $employee->emp_num,
                'name' => $employee->user?->name ?? $employee->emp_num,
                'designation' => $employee->designation,
                'currency' => (string) ($empSalaries->first()?->currency ?? config('params.salary.default_currency', 'AED')),
                'cutoff_month' => $resolvedCutoff,
                'cutoff_label' => $cutoffLabel,
                'completed_months' => $completedMonths,
                'salary_total' => $salaryTotal,
                'latest_net_salary' => $latestSalary,
                'rewards_total' => $rewardsTotal,
                'rewards_count' => $rewardsCount,
                'benefits_total' => $benefitsTotal,
                'benefits_count' => $benefitsCount,
                'combined_total' => $combinedTotal,
                'combined_total_with_benefits' => $combinedTotalWithBenefits,
                'average_per_month' => $perMonth,
                'average_per_month_with_benefits' => $perMonthWithBenefits,
            ];
        });
    }

    /**
     * Resolve completed months up to the cutoff month, respecting same-year joining dates.
     */
    private function completedMonthsForEmployee(Employee $employee, Carbon $cutoffStart): int
    {
        $cutoffMonths = (int) $cutoffStart->month;

        if ($employee->joining_date === null) {
            return $cutoffMonths;
        }

        $joiningStart = Carbon::parse($employee->joining_date)->startOfMonth();

        if ($joiningStart->gt($cutoffStart)) {
            return 0;
        }

        if ($joiningStart->year === $cutoffStart->year) {
            return (int) ($cutoffStart->month - $joiningStart->month + 1);
        }

        return $cutoffMonths;
    }
}
