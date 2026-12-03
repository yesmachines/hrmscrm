<?php

namespace App\Models;

use Database\Factories\BenefitTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property list<string> $allowed_relationships
 * @property list<string> $allowed_documents
 */
#[Fillable([
    'organisation_id',
    'name',
    'code',
    'applies_to',
    'claim_count',
    'minimum_service_year',
    'marital_status',
    'allowed_relationships',
    'status',
    'allowed_documents',
    'claim_form_file',
])]
class BenefitType extends Model
{
    /** @use HasFactory<BenefitTypeFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $hidden = ['claim_form_file'];

    /**
     * @var list<string>
     */
    protected $appends = ['claim_form_url'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organisation_id' => 'integer',
            'claim_count' => 'integer',
            'minimum_service_year' => 'integer',
            'allowed_relationships' => 'array',
            'status' => 'integer',
            'allowed_documents' => 'array',
        ];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return HasMany<BenefitRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(BenefitRequest::class);
    }

    /** @return Attribute<string|null, never> */
    protected function claimFormUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->claim_form_file === null
                ? null
                : route('api.v1.benefits.types.claim-form', $this),
        );
    }
}
