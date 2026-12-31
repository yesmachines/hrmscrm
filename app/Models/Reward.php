<?php

namespace App\Models;

use App\Models\SalesCrm\Employee;
use Database\Factories\RewardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'category_id',
    'submitted_by',
    'claim_no',
    'description',
    'amount',
    'currency',
    'document_file',
    'submitted_date',
    'status',
    'payment_status',
    'approval_amount',
    'total_deduction',
    'total_paid',
    'remaining_payable',
])]
class Reward extends Model
{
    public const STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    public const PAYMENT_STATUSES = ['not_applicable', 'OTP', 'OTPAD', 'paid'];

    /** @use HasFactory<RewardFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $appends = ['document_path', 'rejected_amount'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'submitted_by' => 'integer',
            'amount' => 'decimal:2',
            'approval_amount' => 'decimal:2',
            'total_deduction' => 'decimal:2',
            'total_paid' => 'decimal:2',
            'remaining_payable' => 'decimal:2',
            'submitted_date' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(RewardCategory::class, 'category_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'submitted_by');
    }

    public function approvalStatuses(): HasMany
    {
        return $this->hasMany(RewardApprovalStatus::class, 'reward_id')->orderBy('done_on', 'asc');
    }

    protected function documentPath(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->document_file,
        );
    }

    protected function rejectedAmount(): Attribute
    {
        return Attribute::make(
            get: function (): float {
                if ($this->status === 'pending') {
                    return 0.0;
                }

                return max(0.0, round((float) $this->amount - (float) $this->approval_amount, 2));
            },
        );
    }

    /**
     * Scope a query to pending rewards.
     *
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', 'pending');
    }

    /**
     * Scope a query to approved rewards.
     *
     * @param  Builder<self>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', 'approved');
    }

    /**
     * Scope a query to paid rewards.
     *
     * @param  Builder<self>  $query
     */
    public function scopePaid(Builder $query): void
    {
        $query->where('payment_status', 'paid');
    }

    /**
     * Scope a query to rejected rewards.
     *
     * @param  Builder<self>  $query
     */
    public function scopeRejected(Builder $query): void
    {
        $query->where('status', 'rejected');
    }
}
