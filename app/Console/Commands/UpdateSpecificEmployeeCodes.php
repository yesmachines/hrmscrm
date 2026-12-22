<?php

namespace App\Console\Commands;

use App\Models\SalesCrm\Employee;
use App\Services\EmployeeImportLogFileService;
use App\Support\UaeMobileNumber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Signature('employees:update-specific-codes {--force : Apply the employee code updates (otherwise run a dry run)}')]
#[Description('Update employee codes for Shikku Philip, Basanth Raghavan, and Aiswarya Radhakrishnan Nair matched by emp_num, phone, and email')]
class UpdateSpecificEmployeeCodes extends Command
{
    /**
     * @var list<array{label: string, emp_num: string, phone: string, email: string, new_code: string}>
     */
    private const TARGET_UPDATES = [
        [
            'label' => 'Shikku Philip',
            'emp_num' => 'Y1214-01',
            'phone' => '+971566886721',
            'email' => 'philips@yesmachinery.ae',
            'new_code' => 'YM001',
        ],
        [
            'label' => 'Basanth Raghavan',
            'emp_num' => 'Y1114-02',
            'phone' => '+971508993781',
            'email' => 'basanth@yesmachinery.ae',
            'new_code' => 'YM002',
        ],
        [
            'label' => 'Aiswarya Radhakrishnan Nair',
            'emp_num' => 'Y1114-03',
            'phone' => '+971509456654',
            'email' => 'marketing@yesmachinery.ae',
            'new_code' => 'YM003',
        ],
    ];

    public function handle(EmployeeImportLogFileService $logFiles): int
    {
        $startedAt = now()->toIso8601String();
        $rows = [];
        $errors = [];
        /** @var array<int, array{employee: Employee, new_code: string}> $matched */
        $matched = [];

        foreach (self::TARGET_UPDATES as $target) {
            $candidates = Employee::query()
                ->with('user:id,name,email')
                ->where('emp_num', $target['emp_num'])
                ->get(['id', 'user_id', 'emp_num', 'phone', 'employee_code']);

            if ($candidates->isEmpty()) {
                $errors[] = "No employee found with emp_num [{$target['emp_num']}] ({$target['label']}).";
                $rows[] = ['—', $target['label'], $target['emp_num'], $target['phone'], '—', $target['new_code'], 'Error: not found'];

                continue;
            }

            if ($candidates->count() > 1) {
                $errors[] = "Multiple employees matched emp_num [{$target['emp_num']}] ({$target['label']}).";
                $rows[] = ['—', $target['label'], $target['emp_num'], $target['phone'], '—', $target['new_code'], 'Error: multiple matches'];

                continue;
            }

            $employee = $candidates->sole();
            $normalizedPhone = UaeMobileNumber::normalize($employee->phone) ?? trim((string) $employee->phone);
            if ($normalizedPhone !== $target['phone']) {
                $foundPhone = $employee->phone ?? '—';
                $errors[] = "Phone mismatch for [{$target['emp_num']}] ({$target['label']}): expected {$target['phone']}, found {$foundPhone}.";
                $rows[] = [$employee->id, $employee->user?->name ?? $target['label'], $employee->emp_num, $foundPhone, $employee->employee_code ?? '—', $target['new_code'], 'Error: phone mismatch'];

                continue;
            }

            $actualEmail = Str::lower(trim((string) $employee->user?->email));
            if ($actualEmail !== Str::lower($target['email'])) {
                $foundEmail = $employee->user?->email ?? '—';
                $errors[] = "Email mismatch for [{$target['emp_num']}] ({$target['label']}): expected {$target['email']}, found {$foundEmail}.";
                $rows[] = [$employee->id, $employee->user?->name ?? $target['label'], $employee->emp_num, $normalizedPhone, $employee->employee_code ?? '—', $target['new_code'], 'Error: email mismatch'];

                continue;
            }

            $matched[$employee->id] = [
                'employee' => $employee,
                'new_code' => $target['new_code'],
            ];

            $action = $employee->employee_code === $target['new_code'] ? 'unchanged' : 'will update';
            $rows[] = [
                $employee->id,
                $employee->user?->name ?? $target['label'],
                $employee->emp_num,
                $normalizedPhone,
                $employee->employee_code ?? '—',
                $target['new_code'],
                $action,
            ];
        }

        $matchedIds = array_keys($matched);
        $targetCodes = array_column(self::TARGET_UPDATES, 'new_code');

        $conflicts = Employee::query()
            ->whereIn('employee_code', $targetCodes)
            ->when($matchedIds !== [], fn ($query) => $query->whereNotIn('id', $matchedIds))
            ->get(['id', 'emp_num', 'employee_code']);

        foreach ($conflicts as $conflict) {
            $errors[] = "Target code [{$conflict->employee_code}] is already assigned to another employee (ID {$conflict->id}, emp_num {$conflict->emp_num}).";
        }

        $this->table(['ID', 'Name', 'Emp no.', 'Phone', 'Old code', 'New code', 'Result'], $rows);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            $this->error('Validation failed. No changes were saved.');

            return self::FAILURE;
        }

        /** @var array<int, string> $updates */
        $updates = [];
        $unchangedCount = 0;
        $records = [];

        foreach ($matched as $id => $entry) {
            $employee = $entry['employee'];
            $oldCode = $employee->employee_code;
            $newCode = $entry['new_code'];
            $action = $oldCode === $newCode ? 'unchanged' : 'updated';

            if ($action === 'updated') {
                $updates[$id] = $newCode;
            } else {
                $unchangedCount++;
            }

            $records[] = [
                'employee_id' => $employee->id,
                'employee_number' => $employee->emp_num,
                'employee_name' => $employee->user?->name,
                'action' => $action,
                'changes' => [
                    'Employee Code' => [
                        'old' => $oldCode,
                        'new' => $newCode,
                    ],
                ],
            ];
        }

        $this->line(sprintf('Ready to update: %d | Unchanged: %d | Errors: 0', count($updates), $unchangedCount));

        if (! $this->option('force')) {
            $this->info('Dry run only. No changes were saved. Rerun with --force to apply.');

            return self::SUCCESS;
        }

        if ($updates !== []) {
            DB::connection((new Employee)->getConnectionName())->transaction(function () use ($updates): void {
                Employee::withoutTimestamps(function () use ($updates): void {
                    // Clear existing codes on the 3 target rows first so the 3-way rotation cannot collide with a unique index.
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
            'status' => 'completed',
            'file_name' => 'Specific employee code update (employees:update-specific-codes)',
            'started_at' => $startedAt,
            'completed_at' => now()->toIso8601String(),
            'actor' => [
                'id' => null,
                'name' => 'Artisan CLI (employees:update-specific-codes)',
            ],
            'summary' => [
                'created' => 0,
                'updated' => count($updates),
                'unchanged' => $unchangedCount,
                'processed' => count($records),
                'error_count' => 0,
                'warning_count' => 0,
            ],
            'records' => $records,
            'errors' => [],
            'warnings' => [],
        ]);

        $this->info('Updated '.count($updates).' employee code(s).');
        $this->line('Log file: '.Storage::disk('local')->path($logFiles->path($batchId)));

        return self::SUCCESS;
    }
}
