<?php

namespace App\Services;

use App\Models\MonthlySalary;
use App\Models\MonthlySalaryHistory;
use App\Models\SalesCrm\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonthlySalaryService
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values, int $actorId, ?string $actorName, string $action = 'created', bool $updateExisting = false): MonthlySalary
    {
        return DB::transaction(function () use ($values, $actorId, $actorName, $action, $updateExisting): MonthlySalary {
            $matches = Employee::query()->where('employee_code', $values['employee_id'])->limit(2)->get();
            if ($matches->count() > 1) {
                throw ValidationException::withMessages([
                    'employee_id' => 'The employee code is not unique.',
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
                ->where('employee_id', $employee->employee_code)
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
                'total_deductions',
                'net_salary',
                'currency',
                'salary_month',
                'remark',
                'remark_visible_to_employee',
                'status',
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

            $currency = strtoupper(trim((string) ($values['currency'] ?? '')));
            $currency = $currency === '' ? config('params.salary.default_currency') : $currency;
            if (! in_array($currency, config('params.salary.currencies'), true)) {
                throw ValidationException::withMessages([
                    'currency' => 'Currency must be one of: '.implode(', ', config('params.salary.currencies')).'.',
                ]);
            }

            $attributes = [
                'employee_id' => $employee->employee_code,
                'gross_salary' => $gross,
                'total_deductions' => $deductions,
                'net_salary' => round($gross - $deductions, 2),
                'currency' => $currency,
                'salary_month' => $month,
                'remark' => $values['remark'] ?? null,
                'remark_visible_to_employee' => (bool) ($values['remark_visible_to_employee'] ?? false),
                'status' => 1,
            ];

            if ($salary) {
                $salary->fill($attributes);
                $salary->save();
            } else {
                $salary = MonthlySalary::query()->create($attributes);
            }

            MonthlySalaryHistory::query()->create([
                'monthly_salary_id' => $salary->id,
                'employee_id' => $employee->employee_code,
                'actor_id' => $actorId,
                'actor_name' => $actorName,
                'action' => $action,
                'old_values' => $oldValues,
                'new_values' => $attributes,
            ]);

            return $salary;
        });
    }

    /**
     * @param  list<string>|null  $employeeCodes
     * @return array<int, array<string, mixed>>
     */
    public function previousMonthRecords(string $targetMonth, ?array $employeeCodes = null): array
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

        if ($employeeCodes !== null) {
            $query->whereIn('employee_id', $employeeCodes);
        }

        return $query->get()->filter(
            fn (MonthlySalary $salary): bool => $salary->employee?->status === 1,
        )->values()->map(fn (MonthlySalary $salary): array => [
            'employee_id' => $salary->employee_id,
            'employee_code' => $salary->employee_id,
            'employee_name' => $salary->employee?->user?->name,
            'gross_salary' => $salary->gross_salary,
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
    public function copyPreviousMonth(string $targetMonth, array $records, int $actorId, ?string $actorName): int
    {
        return DB::transaction(function () use ($targetMonth, $records, $actorId, $actorName): int {
            $copied = 0;
            foreach ($records as $record) {
                $this->save([
                    ...$record,
                    'salary_month' => $targetMonth,
                ], $actorId, $actorName, 'copied');
                $copied++;
            }

            return $copied;
        });
    }

    public function recordDeletion(MonthlySalary $salary, int $actorId, ?string $actorName): void
    {
        $values = $salary->only([
            'employee_id',
            'gross_salary',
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
