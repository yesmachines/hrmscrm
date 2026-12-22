<?php

namespace App\Services;

use App\Models\EmployeeDocument;
use App\Models\SalesCrm\Employee;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class EmployeeDocumentReminderService
{
    public const FILTERS = [
        'critical' => 'Urgent (< 30 Days)',
        'warning' => 'Upcoming (< 90 Days)',
        'expired' => 'Already Expired',
    ];

    /**
     * @return list<array{value: string, label: string}>
     */
    public function filterOptions(): array
    {
        return array_map(
            fn (string $value, string $label): array => [
                'value' => $value,
                'label' => $label,
            ],
            array_keys(self::FILTERS),
            array_values(self::FILTERS),
        );
    }

    /**
     * @return list<string>
     */
    public function filterValues(): array
    {
        return array_keys(self::FILTERS);
    }

    public function remindersQuery(?string $filter = null, ?string $search = null, ?int $employeeId = null): Builder
    {
        $today = Carbon::today();
        $ninetyDaysFromToday = (clone $today)->addDays(90);

        $query = EmployeeDocument::query()
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<=', $ninetyDaysFromToday);

        if ($employeeId !== null) {
            $query->where('employee_id', $employeeId);
        }

        if ($filter === 'expired') {
            $query->where('expiry_date', '<', $today);
        } elseif ($filter === 'critical') {
            $query->whereBetween('expiry_date', [$today, (clone $today)->addDays(30)]);
        } elseif ($filter === 'warning') {
            $query->whereBetween('expiry_date', [(clone $today)->addDays(31), $ninetyDaysFromToday]);
        }

        $search = trim((string) $search);

        if ($search !== '') {
            $matchingEmployeeIds = $employeeId === null
                ? Employee::query()
                    ->where('emp_num', 'like', "%{$search}%")
                    ->orWhereHas('user', function (Builder $userQuery) use ($search): void {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->pluck('id')
                : collect();

            $query->where(function (Builder $documentQuery) use ($search, $matchingEmployeeIds): void {
                $documentQuery->where('document_number', 'like', "%{$search}%")
                    ->orWhereHas('documentType', function (Builder $typeQuery) use ($search): void {
                        $typeQuery->where('document_name', 'like', "%{$search}%");
                    });

                if ($matchingEmployeeIds->isNotEmpty()) {
                    $documentQuery->orWhereIn('employee_id', $matchingEmployeeIds);
                }
            });
        }

        return $query->orderBy('expiry_date');
    }

    public function daysRemaining(?CarbonInterface $expiryDate, ?CarbonInterface $today = null): ?int
    {
        if ($expiryDate === null) {
            return null;
        }

        return (int) ($today ?? Carbon::today())->diffInDays($expiryDate, false);
    }

    public function urgencyFor(?int $daysRemaining): string
    {
        return match (true) {
            $daysRemaining === null => 'normal',
            $daysRemaining < 0 => 'expired',
            $daysRemaining <= 30 => 'critical',
            default => 'warning',
        };
    }
}
