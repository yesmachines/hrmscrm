<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MonthlySalary;
use App\Models\SalesCrm\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalaryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);

        $employee = Employee::query()->where('user_id', $request->user()->id)->first();
        if (! $employee || blank($employee->emp_num)) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        if (Employee::query()->where('emp_num', $employee->emp_num)->whereKeyNot($employee->id)->exists()) {
            return $this->errorResponse('Employee number is not unique.', 409);
        }

        $salaries = MonthlySalary::query()
            ->active()
            ->where('employee_id', $employee->emp_num)
            ->when(
                isset($validated['year']),
                fn (Builder $query) => $query->whereYear('salary_month', (int) $validated['year']),
            )
            ->orderByDesc('salary_month')
            ->get()
            ->map(fn (MonthlySalary $salary): array => [
                'id' => $salary->id,
                'salary_month' => $salary->salary_month->format('Y-m'),
                'gross_salary' => $salary->gross_salary,
                'deduction_type' => $salary->deduction_type,
                'total_deductions' => $salary->total_deductions,
                'net_salary' => $salary->net_salary,
                'currency' => $salary->currency,
                'remark' => $salary->remark_visible_to_employee ? $salary->remark : null,
            ]);

        return $this->successResponse($salaries, 'Monthly salary history fetched successfully.');
    }
}
