<?php

namespace App\Console\Commands;

use App\Models\SalesCrm\Employee;
use App\Support\UaeMobileNumber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('employees:normalize-phones {--force : Save the normalised numbers (otherwise a dry run)}')]
#[Description('Normalise active employee phone numbers to the UAE mobile format +9715XXXXXXXX')]
class NormalizeEmployeePhones extends Command
{
    public function handle(): int
    {
        $employees = Employee::query()
            ->where('status', 1)
            ->orderBy('id')
            ->get(['id', 'emp_num', 'phone']);

        /** @var array<int, string> $normalizedById */
        $normalizedById = [];
        $rows = [];
        $invalidCount = 0;
        $blankCount = 0;

        foreach ($employees as $employee) {
            $phone = trim((string) $employee->phone);

            if ($phone === '') {
                $blankCount++;

                continue;
            }

            $normalized = UaeMobileNumber::normalize($phone);

            if ($normalized === null) {
                $invalidCount++;
                $rows[] = [$employee->id, $employee->emp_num, $phone, '—', 'invalid (fix manually)'];

                continue;
            }

            $normalizedById[$employee->id] = $normalized;
        }

        $idsByNumber = [];
        foreach ($normalizedById as $id => $number) {
            $idsByNumber[$number][] = $id;
        }

        $duplicateIds = collect($idsByNumber)
            ->filter(fn (array $ids): bool => count($ids) > 1)
            ->flatten()
            ->all();

        /** @var array<int, string> $updates */
        $updates = [];
        $unchangedCount = 0;

        foreach ($employees as $employee) {
            if (! isset($normalizedById[$employee->id])) {
                continue;
            }

            $normalized = $normalizedById[$employee->id];

            if (in_array($employee->id, $duplicateIds, true)) {
                $sharedWith = implode(', ', array_diff($idsByNumber[$normalized], [$employee->id]));
                $rows[] = [$employee->id, $employee->emp_num, $employee->phone, $normalized, "duplicate of id {$sharedWith} (fix manually)"];

                continue;
            }

            if ($employee->phone === $normalized) {
                $unchangedCount++;

                continue;
            }

            $updates[$employee->id] = $normalized;
            $rows[] = [$employee->id, $employee->emp_num, $employee->phone, $normalized, 'will update'];
        }

        if ($rows !== []) {
            $this->table(['ID', 'Emp no.', 'Current phone', 'Normalised', 'Result'], $rows);
        }

        $duplicateCount = count($duplicateIds);
        $this->line(sprintf(
            'To update: %d | Already normalised: %d | Blank: %d | Invalid: %d | Duplicates: %d',
            count($updates),
            $unchangedCount,
            $blankCount,
            $invalidCount,
            $duplicateCount,
        ));

        if ($invalidCount > 0 || $duplicateCount > 0) {
            $this->warn('Invalid and duplicate numbers are skipped. Correct them manually and rerun the command.');
        }

        if (! $this->option('force')) {
            $this->info('Dry run only. No changes were saved. Rerun with --force to apply.');

            return self::SUCCESS;
        }

        $updatedCount = DB::connection((new Employee)->getConnectionName())->transaction(function () use ($updates): int {
            $updatedCount = 0;

            foreach ($updates as $id => $phone) {
                $updatedCount += Employee::query()->whereKey($id)->where('status', 1)->update(['phone' => $phone]);
            }

            return $updatedCount;
        });

        $this->info('Updated '.$updatedCount.' employee phone number(s).');

        return self::SUCCESS;
    }
}
