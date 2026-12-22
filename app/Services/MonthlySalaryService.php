<?php

namespace App\Services;

use App\Models\MonthlySalary;
use App\Models\MonthlySalaryHistory;
use App\Models\SalesCrm\Employee;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonthlySalaryService
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function save(
        array $values,
        int $actorId,
        ?string $actorName,
        string $action = 'created',
        bool $updateExisting = false,
        ?int $status = null,
        ?string $importBatchId = null,
    ): MonthlySalary {
        $employee = null;
        $salary = DB::transaction(function () use ($values, $actorId, $actorName, $action, $updateExisting, $status, $importBatchId, &$employee): MonthlySalary {
            $matches = Employee::query()->where('emp_num', $values['employee_id'])->limit(2)->get();
            if ($matches->count() > 1) {
                throw ValidationException::withMessages([
                    'employee_id' => 'The employee number is not unique.',
                ]);
            }
            $employee = $matches->first();
            if (! $employee || (! $updateExisting && $employee->status !== 1)) {
                throw ValidationException::withMessages([
                    'employee_id' => 'Select an active employee.',
                ]);
            }

            $month = $values['salary_month'];
            $salary = MonthlySalary::query()
                ->where('employee_id', $employee->emp_num)
                ->where('salary_month', $month)
                ->lockForUpdate()
                ->first();

            if ($updateExisting && ! $salary) {
                throw ValidationException::withMessages([
                    'employee_id' => 'This salary record no longer exists.',
                ]);
            }

            if (! $updateExisting && $salary) {
                throw ValidationException::withMessages([
                    'employee_id' => 'A salary record already exists for this employee and month. Edit the existing record instead.',
                ]);
            }
            $oldValues = $salary?->only([
                'employee_id',
                'gross_salary',
                'deduction_type',
                'total_deductions',
                'net_salary',
                'currency',
                'salary_month',
                'remark',
                'remark_visible_to_employee',
                'status',
                'import_batch_id',
            ]);

            $gross = round((float) $values['gross_salary'], 2);
            $deductions = round((float) ($values['total_deductions'] ?? 0), 2);
            if (! is_finite($gross) || ! is_finite($deductions)
                || $gross <= 0 || $gross > 9999999999.99
                || $deductions < 0 || $deductions > $gross) {
                throw ValidationException::withMessages([
                    'total_deductions' => 'Deductions must be non-negative and cannot exceed gross salary.',
                ]);
            }

            if (! array_key_exists('net_salary', $values)
                || $values['net_salary'] === null
                || $values['net_salary'] === '') {
                throw ValidationException::withMessages([
                    'net_salary' => 'Net salary is required.',
                ]);
            }

            $net = round((float) $values['net_salary'], 2);
            if (! is_finite($net) || $net < 0 || $net > $gross) {
                throw ValidationException::withMessages([
                    'net_salary' => 'Net salary must be non-negative and cannot exceed gross salary.',
                ]);
            }

            $currency = strtoupper(trim((string) ($values['currency'] ?? '')));
            $currency = $currency === '' ? config('params.salary.default_currency') : $currency;
            if (! in_array($currency, config('params.salary.currencies'), true)) {
                throw ValidationException::withMessages([
                    'currency' => 'Currency must be one of: '.implode(', ', config('params.salary.currencies')).'.',
                ]);
            }

            $deductionType = array_key_exists('deduction_type', $values)
                ? (filled($values['deduction_type']) ? trim((string) $values['deduction_type']) : null)
                : $salary?->deduction_type;

            $attributes = [
                'employee_id' => $employee->emp_num,
                'gross_salary' => $gross,
                'deduction_type' => $deductionType,
                'total_deductions' => $deductions,
                'net_salary' => $net,
                'currency' => $currency,
                'salary_month' => $month,
                'remark' => $values['remark'] ?? null,
                'remark_visible_to_employee' => (bool) ($values['remark_visible_to_employee'] ?? false),
                'status' => $salary?->status ?? $status ?? MonthlySalary::STATUS_ACTIVE,
                'import_batch_id' => $salary?->import_batch_id ?? $importBatchId,
            ];

            if ($salary) {
                $salary->fill($attributes);
                $salary->save();
            } else {
                $salary = MonthlySalary::query()->create($attributes);
            }

            MonthlySalaryHistory::query()->create([
                'monthly_salary_id' => $salary->id,
                'employee_id' => $employee->emp_num,
                'actor_id' => $actorId,
                'actor_name' => $actorName,
                'action' => $action,
                'old_values' => $oldValues,
                'new_values' => $attributes,
            ]);

            return $salary;
        });

        if (! $updateExisting && $salary->status === MonthlySalary::STATUS_ACTIVE && $employee !== null) {
            $monthLabel = Carbon::parse($values['salary_month'])->format('F Y');
            app(NotificationService::class)->notifyEmployee(
                employee: $employee,
                event: NotificationType::SalaryPublished,
                module: NotificationModule::Salary,
                title: 'Salary Statement Available',
                body: "Your salary statement for {$monthLabel} is now available.",
                entityId: (int) $salary->id,
                route: '/salaries',
                actorName: $actorName,
            );
        }

        return $salary;
    }

    /**
     * @param  list<string>|null  $employeeNumbers
     * @return array<int, array<string, mixed>>
     */
    public function previousMonthRecords(string $targetMonth, ?array $employeeNumbers = null): array
    {
        $previousMonth = Carbon::parse($targetMonth)->subMonth()->startOfMonth()->toDateString();
        $query = MonthlySalary::query()
            ->active()
            ->forMonth($previousMonth)
            ->with('employee.user:id,name')
            ->orderBy('employee_id');
        $targetMonth = Carbon::parse($targetMonth)->startOfMonth()->toDateString();
        $query->whereNotIn('employee_id', MonthlySalary::query()
            ->where('salary_month', $targetMonth)
            ->select('employee_id'));

        if ($employeeNumbers !== null) {
            $query->whereIn('employee_id', $employeeNumbers);
        }

        return $query->get()->filter(
            fn (MonthlySalary $salary): bool => $salary->employee?->status === 1,
        )->values()->map(fn (MonthlySalary $salary): array => [
            'employee_id' => $salary->employee_id,
            'employee_name' => $salary->employee?->user?->name,
            'gross_salary' => $salary->gross_salary,
            'deduction_type' => $salary->deduction_type,
            'total_deductions' => $salary->total_deductions,
            'net_salary' => $salary->net_salary,
            'currency' => $salary->currency,
            'remark' => $salary->remark,
            'remark_visible_to_employee' => $salary->remark_visible_to_employee,
        ])->all();
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    public function copyPreviousMonth(
        string $targetMonth,
        array $records,
        int $actorId,
        ?string $actorName,
        int $status = MonthlySalary::STATUS_ACTIVE,
    ): int {
        return DB::transaction(function () use ($targetMonth, $records, $actorId, $actorName, $status): int {
            $copied = 0;
            foreach ($records as $record) {
                $this->save([
                    ...$record,
                    'salary_month' => $targetMonth,
                ], $actorId, $actorName, 'copied', status: $status);
                $copied++;
            }

            return $copied;
        });
    }

    /**
     * @param  list<int>  $salaryIds
     */
    public function activateDrafts(array $salaryIds, int $actorId, ?string $actorName): int
    {
        $salaryIds = array_values(array_unique(array_map('intval', $salaryIds)));
        if ($salaryIds === []) {
            throw ValidationException::withMessages([
                'ids' => 'Select at least one draft salary to activate.',
            ]);
        }

        $salaries = DB::transaction(function () use ($salaryIds, $actorId, $actorName) {
            $salaries = MonthlySalary::query()
                ->whereIn('id', $salaryIds)
                ->lockForUpdate()
                ->get();

            if ($salaries->count() !== count($salaryIds)
                || $salaries->contains(fn (MonthlySalary $salary): bool => $salary->status !== MonthlySalary::STATUS_DRAFT)) {
                throw ValidationException::withMessages([
                    'ids' => 'One or more selected salary records are no longer drafts. Refresh and try again.',
                ]);
            }

            foreach ($salaries as $salary) {
                $oldValues = $salary->only([
                    'employee_id',
                    'gross_salary',
                    'deduction_type',
                    'total_deductions',
                    'net_salary',
                    'currency',
                    'salary_month',
                    'remark',
                    'remark_visible_to_employee',
                    'status',
                    'import_batch_id',
                ]);

                $salary->status = MonthlySalary::STATUS_ACTIVE;
                $salary->save();

                MonthlySalaryHistory::query()->create([
                    'monthly_salary_id' => $salary->id,
                    'employee_id' => $salary->employee_id,
                    'actor_id' => $actorId,
                    'actor_name' => $actorName,
                    'action' => 'activated',
                    'old_values' => $oldValues,
                    'new_values' => $salary->only([
                        'employee_id',
                        'gross_salary',
                        'deduction_type',
                        'total_deductions',
                        'net_salary',
                        'currency',
                        'salary_month',
                        'remark',
                        'remark_visible_to_employee',
                        'status',
                        'import_batch_id',
                    ]),
                ]);
            }

            return $salaries;
        });

        $employeesByEmpNum = Employee::query()
            ->whereIn('emp_num', $salaries->pluck('employee_id')->unique()->values()->all())
            ->get(['id', 'user_id', 'emp_num'])
            ->keyBy('emp_num');

        $notifications = app(NotificationService::class);
        foreach ($salaries as $salary) {
            $employee = $employeesByEmpNum->get($salary->employee_id);
            if ($employee === null) {
                continue;
            }

            $monthLabel = Carbon::parse($salary->salary_month)->format('F Y');
            $notifications->notifyEmployee(
                employee: $employee,
                event: NotificationType::SalaryPublished,
                module: NotificationModule::Salary,
                title: 'Salary Statement Available',
                body: "Your salary statement for {$monthLabel} is now available.",
                entityId: (int) $salary->id,
                route: '/salaries',
                actorName: $actorName,
            );
        }

        return $salaries->count();
    }

    public function recordDeletion(MonthlySalary $salary, int $actorId, ?string $actorName): void
    {
        $values = $salary->only([
            'employee_id',
            'gross_salary',
            'deduction_type',
            'total_deductions',
            'net_salary',
            'currency',
            'salary_month',
            'remark',
            'remark_visible_to_employee',
            'status',
        ]);

        DB::transaction(function () use ($salary, $actorId, $actorName, $values): void {
            MonthlySalaryHistory::query()->create([
                'monthly_salary_id' => $salary->id,
                'employee_id' => $salary->employee_id,
                'actor_id' => $actorId,
                'actor_name' => $actorName,
                'action' => 'deleted',
                'old_values' => $values,
                'new_values' => $values,
            ]);
            $salary->delete();
        });
    }
}
