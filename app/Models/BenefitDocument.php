<?php

namespace App\Models;

use Database\Factories\BenefitDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $expiry_date
 */
#[Fillable([
    'benefit_request_id',
    'document_name',
    'document_file',
    'status',
    'expiry_date',
])]
class BenefitDocument extends Model
{
    /** @use HasFactory<BenefitDocumentFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $hidden = ['document_file'];

    /**
     * @var list<string>
     */
    protected $appends = ['download_url'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'benefit_request_id' => 'integer',
            'expiry_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<BenefitRequest, $this> */
    public function benefitRequest(): BelongsTo
    {
        return $this->belongsTo(BenefitRequest::class);
    }

    /** @return Attribute<string, never> */
    protected function downloadUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): string => route('api.v1.benefits.documents.download', [
                'benefitRequest' => $this->benefit_request_id,
                'benefitDocument' => $this->id,
            ]),
        );
    }
}
