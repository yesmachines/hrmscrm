<?php

namespace App\Console\Commands;

use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

#[Signature('employees:reset-passwords {--force : Save the updated passwords (otherwise a dry run)} {--active : Only reset passwords for active employees (status = 1)}')]
#[Description('Reset employee user passwords to 123456@<passport_dob_year><last_4_phone_digits>')]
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

        $employees = $query->get(['id', 'user_id', 'emp_num', 'phone', 'status']);
        $profiles = Employee::profilesFor($employees);

        /** @var array<int, string> $updates */
        $updates = [];
        $rows = [];
        $skippedNoUser = 0;
        $skippedNoDob = 0;
        $skippedNoPhone = 0;

        foreach ($employees as $employee) {
            if (! $employee->user) {
                $skippedNoUser++;
                $rows[] = [$employee->id, $employee->emp_num, '-', '-', '-', 'skipped (no user)'];

                continue;
            }

            $profile = $profiles->get($employee->id);
            $dobPassport = $profile?->dob_passport;

            if ($dobPassport === null) {
                $skippedNoDob++;
                $rows[] = [$employee->id, $employee->emp_num, $employee->user->email, '-', (string) $employee->phone, 'skipped (missing dob_passport)'];

                continue;
            }

            $digits = preg_replace('/\D+/', '', (string) $employee->phone) ?? '';

            if (strlen($digits) < 4) {
                $skippedNoPhone++;
                $rows[] = [$employee->id, $employee->emp_num, $employee->user->email, $dobPassport->format('Y'), (string) $employee->phone, 'skipped (phone < 4 digits)'];

                continue;
            }

            $year = $dobPassport->format('Y');
            $last4 = substr($digits, -4);
            $plainPassword = '123456@'.$year.$last4;

            $updates[$employee->user->id] = $plainPassword;
            $rows[] = [$employee->id, $employee->emp_num, $employee->user->email, $year, $last4, $plainPassword];
        }

        if ($rows !== []) {
            $this->table(['Emp ID', 'Emp No.', 'Email', 'DOB Year', 'Phone Last 4', 'New Password / Status'], $rows);
        }

        $this->line(sprintf(
            'Ready to update: %d | Skipped (no user): %d | Skipped (missing dob_passport): %d | Skipped (phone < 4 digits): %d',
            count($updates),
            $skippedNoUser,
            $skippedNoDob,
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
}
