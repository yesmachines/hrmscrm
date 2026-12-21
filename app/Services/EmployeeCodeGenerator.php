<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use Illuminate\Support\Str;

class EmployeeCodeGenerator
{
    public function prefixForOrganisation(?int $organisationId): ?string
    {
        if ($organisationId === null) {
            return null;
        }

        $organisation = Organisation::query()->find($organisationId);
        if ($organisation === null) {
            return null;
        }

        $prefix = preg_replace('/[^A-Z0-9]/', '', Str::upper((string) $organisation->short_name)) ?? '';
        if ($prefix === '') {
            return null;
        }

        return substr($prefix, 0, 240);
    }

    public function formatCode(string $prefix, int $sequence): string
    {
        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    public function generate(Employee $employee): ?string
    {
        $prefix = $this->prefixForOrganisation($employee->organisation_id);
        if ($prefix === null) {
            return null;
        }

        $existingCodes = Employee::query()
            ->whereNotNull('employee_code')
            ->where('employee_code', 'like', $prefix.'%')
            ->when($employee->getKey() !== null, fn ($query) => $query->where('id', '<>', $employee->getKey()))
            ->pluck('employee_code');

        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/';
        $maxSequence = 0;

        foreach ($existingCodes as $existingCode) {
            if (preg_match($pattern, (string) $existingCode, $matches) === 1) {
                $maxSequence = max($maxSequence, (int) $matches[1]);
            }
        }

        $sequence = $maxSequence + 1;
        $code = $this->formatCode($prefix, $sequence);

        while (Employee::query()
            ->where('employee_code', $code)
            ->when($employee->getKey() !== null, fn ($query) => $query->where('id', '<>', $employee->getKey()))
            ->exists()) {
            $code = $this->formatCode($prefix, ++$sequence);
        }

        return $code;
    }
}
