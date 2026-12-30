<?php

namespace App\Models;

use App\Models\SalesCrm\Employee;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'deduction_type_id',
    'employee_id',
    'deduction_no',
    'total_amount',
    'currency',
    'paid_back',
    'deduction_start',
    'through_months',
    'installment_amount',
    'created_by',
    'remark',
    'status',
])]

class Deduction extends Model
{
    public const STATUSES = ['pending', 'active', 'completed', 'cancelled'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deduction_type_id' => 'integer',
            'employee_id' => 'integer',
            'deduction_no' => 'string',
            'total_amount' => 'decimal:2',
            'paid_back' => 'string',
            'deduction_start' => 'date',
            'through_months' => 'integer',
            'installment_amount' => 'decimal:2',
            'created_by' => 'integer',
            'status' => 'string',
        ];
    }

    public function deductionType(): BelongsTo
    {
        return $this->belongsTo(DeductionType::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(DeductionHistory::class);
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(DeductionRecovery::class);
    }
}
