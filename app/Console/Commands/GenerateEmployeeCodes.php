<?php

namespace App\Console\Commands;

use App\Models\SalesCrm\Employee;
use App\Services\EmployeeCodeGenerator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('employees:generate-codes {--force : Apply generated codes (otherwise run a dry run)}')]
#[Description('Generate missing employee codes from organisation prefix, joining date, and employee ID')]
class GenerateEmployeeCodes extends Command
{
    public function handle(EmployeeCodeGenerator $codeGenerator): int
    {
        $updates = [];
        $rows = [];

        $employees = Employee::query()
            ->where(function ($query): void {
                $query->whereNull('employee_code')->orWhere('employee_code', '');
            })
            ->orderBy('id')
            ->get(['id', 'organisation_id', 'joining_date', 'employee_code']);

        foreach ($employees as $employee) {
            $code = $codeGenerator->generate($employee);
            if ($code === null) {
                $rows[] = [$employee->id, $employee->organisation_id ?? '—', $employee->joining_date?->format('Y-m-d') ?? '—', 'Skipped: missing organisation, prefix, or joining date'];

                continue;
            }

            $updates[$employee->id] = $code;
            $rows[] = [$employee->id, $employee->organisation_id, $employee->joining_date->format('Y-m-d'), $code];
        }

        if ($rows !== []) {
            $this->table(['ID', 'Organisation ID', 'Joining date', 'Result / generated code'], $rows);
        }

        $this->line('Ready to generate: '.count($updates).' | Skipped: '.(count($rows) - count($updates)));

        if (! $this->option('force')) {
            $this->info('Dry run only. No changes were saved. Rerun with --force to apply.');

            return self::SUCCESS;
        }

        DB::connection('salescrm')->transaction(function () use ($updates): void {
            foreach ($updates as $id => $code) {
                Employee::query()
                    ->whereKey($id)
                    ->where(function ($query): void {
                        $query->whereNull('employee_code')->orWhere('employee_code', '');
                    })
                    ->update(['employee_code' => $code]);
            }
        });

        $this->info('Generated '.count($updates).' employee code(s).');

        return self::SUCCESS;
    }
}
