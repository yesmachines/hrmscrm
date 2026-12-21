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
        $completedMonths = (int) $cutoffStart->month;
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

        // 2. Rewards (Paid + Approved)
        $earnedRewards = Reward::query()
            ->where('submitted_by', $employee->id)
            ->whereIn('status', ['approved', 'paid'])
            ->whereBetween('submitted_date', [$yearStart, $cutoffEnd]);

        $rewardsTotal = round((float) (clone $earnedRewards)->sum('amount'), 2);
        $rewardsCount = (int) (clone $earnedRewards)->count();

        $pendingRewards = Reward::query()
            ->where('submitted_by', $employee->id)
            ->where('status', 'pending')
            ->whereBetween('submitted_date', [$yearStart, $cutoffEnd]);

        $rewardsPendingTotal = round((float) (clone $pendingRewards)->sum('amount'), 2);
        $rewardsPendingCount = (int) (clone $pendingRewards)->count();

        // 3. Benefits (Paid + Approved)
        $earnedBenefits = BenefitRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['approved', 'paid'])
            ->whereBetween('request_date', [$yearStart->toDateString(), $cutoffEnd->toDateString()]);

        $benefitsTotal = round((float) (clone $earnedBenefits)->sum('amount'), 2);
        $benefitsCount = (int) (clone $earnedBenefits)->count();

        $pendingBenefits = BenefitRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'submitted')
            ->whereBetween('request_date', [$yearStart->toDateString(), $cutoffEnd->toDateString()]);

        $benefitsPendingTotal = round((float) (clone $pendingBenefits)->sum('amount'), 2);
        $benefitsPendingCount = (int) (clone $pendingBenefits)->count();

        $combinedTotal = round($salaryTotal + $rewardsTotal + $benefitsTotal, 2);
        $perMonth = $completedMonths > 0 ? round($combinedTotal / $completedMonths, 2) : 0.0;

        $currency = $salaries->first()?->currency
            ?? config('params.salary.default_currency', 'AED');

        return [
            'currency' => (string) $currency,
            'cutoff_month' => $resolvedCutoff,
            'cutoff_label' => $cutoffLabel,
            'completed_months' => $completedMonths,
            'salary' => [
                'total_amount' => $salaryTotal,
                'latest_net_salary' => $latestNetSalary,
                'months_count' => $salaries->count(),
            ],
            'rewards' => [
                'total_amount' => $rewardsTotal,
                'claim_count' => $rewardsCount,
                'pending_amount' => $rewardsPendingTotal,
                'pending_count' => $rewardsPendingCount,
            ],
            'benefits' => [
                'total_amount' => $benefitsTotal,
                'claim_count' => $benefitsCount,
                'pending_amount' => $benefitsPendingTotal,
                'pending_count' => $benefitsPendingCount,
            ],
            'net_average_earning' => [
                'combined_total' => $combinedTotal,
                'per_month' => $perMonth,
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
        $completedMonths = (int) $cutoffStart->month;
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
            $completedMonths,
        ): array {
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

            $combinedTotal = round($salaryTotal + $rewardsTotal + $benefitsTotal, 2);
            $perMonth = $completedMonths > 0 ? round($combinedTotal / $completedMonths, 2) : 0.0;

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
                'average_per_month' => $perMonth,
            ];
        });
    }
}
