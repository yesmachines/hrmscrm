<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'deduction_id',
    'recovery_source',
    'source_id',
    'recovered_amount',
    'currency',
    'recovered_on',
    'remark',
    'processed_by',
])]
class DeductionRecovery extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deduction_id' => 'integer',
            'recovery_source' => 'string',
            'source_id' => 'integer',
            'recovered_amount' => 'decimal:2',
            'recovered_on' => 'date',
            'processed_by' => 'integer',
        ];
    }

    public function deduction(): BelongsTo
    {
        return $this->belongsTo(Deduction::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function source(): MorphTo
    {
        return $this->morphTo('source', 'recovery_source', 'source_id');
    }

    public function salary(): BelongsTo
    {
        return $this->belongsTo(MonthlySalary::class, 'source_id');
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class, 'source_id');
    }

    public function benefit(): BelongsTo
    {
        return $this->belongsTo(BenefitRequest::class, 'source_id');
    }
}
