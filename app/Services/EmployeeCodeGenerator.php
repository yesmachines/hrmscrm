<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use Illuminate\Support\Str;

class EmployeeCodeGenerator
{
    public function generate(Employee $employee): ?string
    {
        if ($employee->organisation_id === null || $employee->joining_date === null) {
            return null;
        }

        $organisation = Organisation::query()->find($employee->organisation_id);
        if ($organisation === null) {
            return null;
        }

        $prefix = preg_replace('/[^A-Z0-9]/', '', Str::upper((string) $organisation->short_name)) ?? '';
        if ($prefix === '') {
            return null;
        }

        $baseCode = substr($prefix, 0, 238)
            .'EMP'
            .$employee->joining_date->format('Ymd')
            .str_pad((string) $employee->getKey(), 6, '0', STR_PAD_LEFT);
        $code = $baseCode;
        $suffix = 1;

        while (Employee::query()
            ->where('employee_code', $code)
            ->where('id', '<>', $employee->getKey())
            ->exists()) {
            $code = $baseCode.$suffix++;
        }

        return $code;
    }
}
