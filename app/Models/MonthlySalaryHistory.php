<?php

namespace App\Models;

use App\Models\SalesCrm\Employee;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'monthly_salary_id',
    'employee_id',
    'actor_id',
    'actor_name',
    'action',
    'old_values',
    'new_values',
])]
class MonthlySalaryHistory extends Model
{
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'emp_num');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_values' => 'encrypted:array',
            'new_values' => 'encrypted:array',
        ];
    }
}
