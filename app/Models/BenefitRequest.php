<?php

namespace App\Models;

use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use App\Support\BenefitRequestStatus;
use Carbon\CarbonInterface;
use Database\Factories\BenefitRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $request_date
 * @property bool $is_imported
 * @property int|null $imported_by
 * @property-read Employee|null $employee
 * @property-read User|null $importedByUser
 */
#[Fillable([
    'benefit_type_id',
    'employee_id',
    'request_no',
    'request_date',
    'remarks',
    'status',
    'amount',
    'net_amount',
    'currency',
    'net_amount',
    'relationship',
    'is_imported',
    'imported_by',
])]
class BenefitRequest extends Model
{
    /** @use HasFactory<BenefitRequestFactory> */
    use HasFactory;

    public const ACTIVE_CLAIM_STATUSES = [BenefitRequestStatus::Submitted->value, BenefitRequestStatus::Approved->value, BenefitRequestStatus::Paid->value];

    /**
     * @var list<string>
     */
    protected $hidden = ['is_imported', 'imported_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'benefit_type_id' => 'integer',
            'employee_id' => 'integer',
            'request_date' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'is_imported' => 'boolean',
            'imported_by' => 'integer',
        ];
    }

    /** @return BelongsTo<BenefitType, $this> */
    public function benefitType(): BelongsTo
    {
        return $this->belongsTo(BenefitType::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function importedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    /** @return HasMany<BenefitApprovalStatus, $this> */
    public function approvalStatuses(): HasMany
    {
        return $this->hasMany(BenefitApprovalStatus::class)->orderBy('done_on');
    }

    public function approvedAt(): ?CarbonInterface
    {
        return $this->approvalStatuses->last(fn (BenefitApprovalStatus $entry): bool => $entry->status === BenefitRequestStatus::Approved->value
            && (! $this->is_imported || ! str_starts_with((string) $entry->comments, 'Imported status: '))
        )?->done_on;
    }

    public function paidAt(): ?CarbonInterface
    {
        return $this->approvalStatuses->last(
            fn (BenefitApprovalStatus $entry): bool => $entry->status === BenefitRequestStatus::Paid->value,
        )?->done_on;
    }

    /** @return HasMany<BenefitDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(BenefitDocument::class);
    }
}
