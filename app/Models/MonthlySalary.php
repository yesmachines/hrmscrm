<?php

namespace App\Models;

use App\Models\SalesCrm\Employee;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'employee_id',
    'gross_salary',
    'deduction_type',
    'total_deductions',
    'net_salary',
    'currency',
    'salary_month',
    'remark',
    'remark_visible_to_employee',
    'status',
    'import_batch_id',
])]
class MonthlySalary extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 0;

    public const STATUS_ACTIVE = 1;

    public const DEDUCTION_TYPES = ['LOAN', 'SHORTAGE HOURS'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'total_deductions' => 0,
        'currency' => 'AED',
        'remark_visible_to_employee' => false,
        'status' => self::STATUS_ACTIVE,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gross_salary' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'net_salary' => 'decimal:2',
            'salary_month' => 'date:Y-m-d',
            'remark_visible_to_employee' => 'boolean',
            'status' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'emp_num');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(MonthlySalaryHistory::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeForMonth(Builder $query, string $month): void
    {
        $query->where('salary_month', $month);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeDraft(Builder $query): void
    {
        $query->where('status', self::STATUS_DRAFT);
    }
}
