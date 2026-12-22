<?php

namespace App\Console\Commands;

use App\Models\EmployeeProfile;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use DateTimeInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

#[Signature('employees:reset-passwords {--force : Save the updated passwords (otherwise a dry run)} {--active : Only reset passwords for active employees (status = 1)}')]
#[Description('Reset employee user passwords to 123456@<year><last_4_phone_digits> using dob_passport, dob_personal, joining_date, or created_at')]
class ResetEmployeePasswords extends Command
{
    public function handle(): int
    {
        $query = Employee::query()
            ->with('user')
            ->orderBy('id');

        if ($this->option('active')) {
            $query->where('status', 1);
        }

        $employees = $query->get(['id', 'user_id', 'emp_num', 'phone', 'joining_date', 'created_at', 'status']);
        $profiles = Employee::profilesFor($employees);

        /** @var array<int, string> $updates */
        $updates = [];
        $rows = [];
        $skippedNoUser = 0;
        $skippedNoDate = 0;
        $skippedNoPhone = 0;

        foreach ($employees as $employee) {
            if (! $employee->user) {
                $skippedNoUser++;
                $rows[] = [$employee->id, $employee->emp_num, '-', '-', '-', '-', '-', 'skipped (no user)'];

                continue;
            }

            [$date, $dateSource] = $this->resolveDateAndSource($employee, $profiles->get($employee->id));

            if ($date === null) {
                $skippedNoDate++;
                $rows[] = [$employee->id, $employee->emp_num, $employee->user->name, $employee->user->email, '-', '-', (string) $employee->phone, 'skipped (missing date)'];

                continue;
            }

            $digits = preg_replace('/\D+/', '', (string) $employee->phone) ?? '';

            if (strlen($digits) < 4) {
                $skippedNoPhone++;
                $rows[] = [$employee->id, $employee->emp_num, $employee->user->name, $employee->user->email, $date->format('Y'), $dateSource, (string) $employee->phone, 'skipped (phone < 4 digits)'];

                continue;
            }

            $year = $date->format('Y');
            $last4 = substr($digits, -4);
            $plainPassword = '123456@'.$year.$last4;

            $updates[$employee->user->id] = $plainPassword;
            $rows[] = [$employee->id, $employee->emp_num, $employee->user->name, $employee->user->email, $year, $dateSource, $last4, $plainPassword];
        }

        if ($rows !== []) {
            $this->table(['Emp ID', 'Emp No.', 'Name', 'Email', 'Year', 'Used Column', 'Phone Last 4', 'New Password / Status'], $rows);
        }

        $this->line(sprintf(
            'Ready to update: %d | Skipped (no user): %d | Skipped (missing date): %d | Skipped (phone < 4 digits): %d',
            count($updates),
            $skippedNoUser,
            $skippedNoDate,
            $skippedNoPhone,
        ));

        if (! $this->option('force')) {
            $this->info('Dry run only. No passwords were changed. Rerun with --force to apply.');

            return self::SUCCESS;
        }

        $updatedCount = DB::connection((new User)->getConnectionName())->transaction(function () use ($updates): int {
            $updatedCount = 0;

            foreach ($updates as $userId => $plainPassword) {
                $updatedCount += User::query()
                    ->whereKey($userId)
                    ->update(['password' => Hash::make($plainPassword)]);
            }

            return $updatedCount;
        });

        $this->info('Updated passwords for '.$updatedCount.' user(s).');

        return self::SUCCESS;
    }

    /**
     * @return array{0: DateTimeInterface|null, 1: string}
     */
    private function resolveDateAndSource(Employee $employee, ?EmployeeProfile $profile): array
    {
        $candidates = [
            'dob_passport' => $profile?->dob_passport,
            'dob_personal' => $profile?->dob_personal,
            'joining_date' => $employee->joining_date,
            'created_at' => $employee->created_at,
        ];

        foreach ($candidates as $column => $value) {
            if ($value instanceof DateTimeInterface) {
                return [$value, $column];
            }
        }

        return [null, '-'];
    }
}
