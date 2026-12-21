<?php

namespace App\Console\Commands;

use App\Models\SalesCrm\Employee;
use App\Services\EmployeeCodeGenerator;
use App\Services\EmployeeImportLogFileService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Signature('employees:generate-codes {--force : Apply generated codes (otherwise run a dry run)}')]
#[Description('Regenerate employee codes for active employees in ORG001 format and write a change log file')]
class GenerateEmployeeCodes extends Command
{
    public function handle(
        EmployeeCodeGenerator $codeGenerator,
        EmployeeImportLogFileService $logFiles,
    ): int {
        $startedAt = now()->toIso8601String();
        $employees = Employee::query()
            ->with('user:id,name')
            ->where('status', 1)
            ->orderByRaw('joining_date IS NULL ASC, joining_date ASC, id ASC')
            ->get(['id', 'user_id', 'emp_num', 'organisation_id', 'joining_date', 'employee_code']);

        /** @var array<int, string|null> $prefixesByOrgId */
        $prefixesByOrgId = [];
        /** @var array<string, true> $reservedCodes */
        $reservedCodes = Employee::query()
            ->where('status', '<>', 1)
            ->whereNotNull('employee_code')
            ->where('employee_code', '<>', '')
            ->pluck('employee_code')
            ->flip()
            ->map(fn (): bool => true)
            ->all();

        foreach ($employees as $employee) {
            if ($employee->organisation_id !== null && ! array_key_exists($employee->organisation_id, $prefixesByOrgId)) {
                $prefixesByOrgId[$employee->organisation_id] = $codeGenerator->prefixForOrganisation($employee->organisation_id);
            }

            $prefix = $employee->organisation_id !== null ? ($prefixesByOrgId[$employee->organisation_id] ?? null) : null;
            if ($prefix === null && is_string($employee->employee_code) && $employee->employee_code !== '') {
                $reservedCodes[$employee->employee_code] = true;
            }
        }

        /** @var array<string, int> $nextSequenceByPrefix */
        $nextSequenceByPrefix = [];
        /** @var array<int, string> $updates */
        $updates = [];
        $unchangedCount = 0;
        $rows = [];
        $records = [];
        $errors = [];

        foreach ($employees as $employee) {
            $prefix = $employee->organisation_id !== null ? ($prefixesByOrgId[$employee->organisation_id] ?? null) : null;
            $oldCode = $employee->employee_code;

            if ($prefix === null) {
                $message = 'Skipped: missing organisation or short name';
                $rows[] = [$employee->id, $employee->emp_num, $employee->organisation_id ?? '—', $employee->joining_date?->format('Y-m-d') ?? '—', $oldCode ?? '—', '—', $message];
                $errors[] = [
                    'field' => 'organisation_id',
                    'row' => null,
                    'employee_id' => $employee->id,
                    'number' => $employee->emp_num,
                    'name' => $employee->user?->name,
                    'message' => $message,
                ];

                continue;
            }

            $sequence = $nextSequenceByPrefix[$prefix] ?? 1;
            $newCode = $codeGenerator->formatCode($prefix, $sequence);

            while (isset($reservedCodes[$newCode])) {
                $newCode = $codeGenerator->formatCode($prefix, ++$sequence);
            }

            $nextSequenceByPrefix[$prefix] = $sequence + 1;
            $action = $oldCode === $newCode ? 'unchanged' : 'updated';

            if ($action === 'updated') {
                $updates[$employee->id] = $newCode;
            } else {
                $unchangedCount++;
            }

            $rows[] = [$employee->id, $employee->emp_num, $prefix, $employee->joining_date?->format('Y-m-d') ?? '—', $oldCode ?? '—', $newCode, $action];
            $records[] = [
                'employee_id' => $employee->id,
                'employee_number' => $employee->emp_num,
                'employee_name' => $employee->user?->name,
                'organisation_id' => $employee->organisation_id,
                'organisation_short_name' => $prefix,
                'action' => $action,
                'changes' => [
                    'Employee Code' => [
                        'old' => $oldCode,
                        'new' => $newCode,
                    ],
                ],
            ];
        }

        if ($rows !== []) {
            $this->table(['ID', 'Emp no.', 'Org', 'Joining date', 'Old code', 'New code', 'Result'], $rows);
        }

        $this->line(sprintf(
            'Ready to update: %d | Unchanged: %d | Skipped: %d',
            count($updates),
            $unchangedCount,
            count($errors),
        ));

        if (! $this->option('force')) {
            $this->info('Dry run only. No changes were saved. Rerun with --force to apply.');

            return self::SUCCESS;
        }

        if ($updates !== []) {
            DB::connection((new Employee)->getConnectionName())->transaction(function () use ($updates): void {
                Employee::withoutTimestamps(function () use ($updates): void {
                    // Clear existing codes on the target rows first so renumbering cannot collide with a unique index.
                    Employee::query()
                        ->whereIn('id', array_keys($updates))
                        ->update(['employee_code' => null]);

                    foreach ($updates as $id => $code) {
                        Employee::query()
                            ->whereKey($id)
                            ->update(['employee_code' => $code]);
                    }
                });
            });
        }

        $batchId = (string) Str::uuid();
        $logFiles->write($batchId, [
            'batch_id' => $batchId,
            'status' => $errors === [] ? 'completed' : 'completed_with_errors',
            'file_name' => 'Employee code generation (employees:generate-codes)',
            'started_at' => $startedAt,
            'completed_at' => now()->toIso8601String(),
            'actor' => [
                'id' => null,
                'name' => 'Artisan CLI (employees:generate-codes)',
            ],
            'summary' => [
                'created' => 0,
                'updated' => count($updates),
                'unchanged' => $unchangedCount,
                'skipped' => count($errors),
                'processed' => count($records),
                'error_count' => count($errors),
                'warning_count' => 0,
            ],
            'records' => $records,
            'errors' => $errors,
            'warnings' => [],
        ]);

        $this->info('Updated '.count($updates).' employee code(s).');
        $this->line('Log file: '.Storage::disk('local')->path($logFiles->path($batchId)));

        return self::SUCCESS;
    }
}
