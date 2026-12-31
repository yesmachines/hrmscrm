<?php

namespace App\Models;

use App\Models\SalesCrm\User;
use Database\Factories\BenefitApprovalStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $done_on
 * @property-read User|null $doneByUser
 */
#[Fillable([
    'benefit_request_id',
    'done_by',
    'done_on',
    'comments',
    'status',
    'amount',
    'currency',
])]
class BenefitApprovalStatus extends Model
{
    /** @use HasFactory<BenefitApprovalStatusFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'benefit_request_id' => 'integer',
            'done_by' => 'integer',
            'done_on' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<BenefitRequest, $this> */
    public function benefitRequest(): BelongsTo
    {
        return $this->belongsTo(BenefitRequest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function doneByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
