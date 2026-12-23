<?php

namespace App\Services;

use App\Models\BenefitRequest;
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
        $configured = $override ?: (string) config('params.wallet.cutoff_month', '2026-10');

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $configured) === 1) {
            return $configured;
        }

        return '2026-10';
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
     *         total_amount: float,
     *         claim_count: int,
     *         pending_amount: float,
     *         pending_count: int
     *     },
     *     benefits: array{
     *         total_amount: float,
     *         claim_count: int,
     *         pending_amount: float,
     *         pending_count: int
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

        // 1. Salary (active = Approved/Paid; net_salary is EncryptedDecimal so sum in PHP)
        $salaries = MonthlySalary::query()
            ->active()
            ->whereRaw('LOWER(employee_id) = ?', [mb_strtolower(trim((string) $employee->emp_num))])
            ->whereBetween('salary_month', [$yearStart->toDateString(), $cutoffEnd->toDateString()])
            ->orderByDesc('salary_month')
            ->get(['id', 'net_salary', 'currency', 'salary_month']);

        $salaryTotal = round((float) $salaries->sum(fn (MonthlySalary $s): float => (float) $s->net_salary), 2);
        $latestNetSalary = $salaries->isNotEmpty() ? round((float) $salaries->first()->net_salary, 2) : 0.0;

        // 2. Rewards (Paid + Approved, plus separate status totals)
        $rewardStats = Reward::query()
            ->where('submitted_by', $employee->id)
            ->whereIn('status', ['approved', 'paid', 'pending'])
            ->whereBetween('submitted_date', [$yearStart, $cutoffEnd])
            ->selectRaw('status, COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as total_count')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $rewardsApprovedTotal = round((float) ($rewardStats->get('approved')->total_amount ?? 0), 2);
        $rewardsApprovedCount = (int) ($rewardStats->get('approved')->total_count ?? 0);
        $rewardsPaidTotal = round((float) ($rewardStats->get('paid')->total_amount ?? 0), 2);
        $rewardsPaidCount = (int) ($rewardStats->get('paid')->total_count ?? 0);
        $rewardsTotal = round($rewardsApprovedTotal + $rewardsPaidTotal, 2);
        $rewardsCount = $rewardsApprovedCount + $rewardsPaidCount;
        $rewardsPendingTotal = round((float) ($rewardStats->get('pending')->total_amount ?? 0), 2);
        $rewardsPendingCount = (int) ($rewardStats->get('pending')->total_count ?? 0);

        // 3. Benefits (Paid + Approved, plus separate status totals)
        $benefitStats = BenefitRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['approved', 'paid', 'submitted'])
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
        $benefitsPendingTotal = round((float) ($benefitStats->get('submitted')->total_amount ?? 0), 2);
        $benefitsPendingCount = (int) ($benefitStats->get('submitted')->total_count ?? 0);

        $combinedTotal = round($salaryTotal + $rewardsTotal, 2);
        $combinedTotalWithBenefits = round($salaryTotal + $rewardsTotal + $benefitsTotal, 2);
        $salaryPerMonth = $completedMonths > 0 ? round($salaryTotal / $completedMonths, 2) : 0.0;
        $perMonth = $completedMonths > 0 ? round($combinedTotal / $completedMonths, 2) : 0.0;
        $perMonthWithBenefits = $completedMonths > 0 ? round($combinedTotalWithBenefits / $completedMonths, 2) : 0.0;

        $currency = $salaries->first()?->currency
            ?? config('params.salary.default_currency', 'AED');

        return [
            'currency' => (string) $currency,
            'cutoff_month' => $resolvedCutoff,
            'cutoff_label' => $cutoffLabel,
            'completed_months' => $completedMonths,
            'salary' => [
                'total_amount' => $salaryTotal,
                'per_month' => $salaryPerMonth,
                'latest_net_salary' => $latestNetSalary,
                'months_count' => $salaries->count(),
            ],
            'rewards' => [
                'total_amount' => $rewardsPaidTotal,
                'claim_count' => $rewardsCount,
                'paid_amount' => $rewardsPaidTotal,
                'paid_count' => $rewardsPaidCount,
                'approved_amount' => $rewardsApprovedTotal,
                'approved_count' => $rewardsApprovedCount,
                'pending_amount' => $rewardsTotal,
                'pending_count' => $rewardsPendingCount,
            ],
            'benefits' => [
                'total_amount' => $benefitsPaidTotal,
                'claim_count' => $benefitsCount,
                'paid_amount' => $benefitsPaidTotal,
                'paid_count' => $benefitsPaidCount,
                'approved_amount' => $benefitsApprovedTotal,
                'approved_count' => $benefitsApprovedCount,
                'pending_amount' => $benefitsTotal,
                'pending_count' => $benefitsPendingCount,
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
            ->get(['employee_id', 'net_salary', 'currency', 'salary_month'])
            ->groupBy(fn (MonthlySalary $s): string => mb_strtolower(trim((string) $s->employee_id)));

        $rewardsByEmp = Reward::query()
            ->whereIn('submitted_by', $employeeIds)
            ->whereIn('status', ['approved', 'paid'])
            ->whereBetween('submitted_date', [$yearStart, $cutoffEnd])
            ->selectRaw('submitted_by, SUM(amount) as total_amount, COUNT(*) as total_count')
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
            $salaryTotal = round((float) $empSalaries->sum(fn (MonthlySalary $s): float => (float) $s->net_salary), 2);
            $latestSalary = $empSalaries->isNotEmpty() ? round((float) $empSalaries->first()->net_salary, 2) : 0.0;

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
