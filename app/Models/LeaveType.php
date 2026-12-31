<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'leave_name',
    'code',
    'is_paid',
    'requires_approval',
    'gender',
    'religion',
    'status',
])]
class LeaveType extends Model
{
    use SoftDeletes;

    public $timestamps = false;

    /** @var list<string> */
    protected $appends = ['requires_attachment', 'requires_handover'];

    public static function normalizeGender(?string $gender): ?string
    {
        return match (strtolower(trim($gender ?? ''))) {
            '', 'all' => null,
            'm', 'male' => 'male',
            'f', 'female' => 'female',
            default => strtolower(trim($gender ?? '')),
        };
    }

    public static function normalizeReligion(?string $religion): ?string
    {
        $normalizedReligion = strtolower(trim($religion ?? ''));

        if ($normalizedReligion === '') {
            return null;
        }

        $religionOptions = config('params.leave_type.religion_options', []);
        if (is_array($religionOptions)) {
            foreach ($religionOptions as $religionOption) {
                if (is_string($religionOption) && strtolower($religionOption) === $normalizedReligion) {
                    return $religionOption;
                }
            }
        }

        return match ($normalizedReligion) {
            'hinduism' => 'Hindu',
            'islam', 'islamic' => 'Muslim',
            'christianity' => 'Christian',
            'sikhism' => 'Sikh',
            'buddhism' => 'Buddhist',
            'jainism' => 'Jain',
            'judaism' => 'Jewish',
            default => $religion,
        };
    }

    public static function religionsMatch(?string $firstReligion, ?string $secondReligion): bool
    {
        $firstReligion = self::normalizeReligion($firstReligion);
        $secondReligion = self::normalizeReligion($secondReligion);

        $normalizedFirstReligion = strtolower($firstReligion ?? '');
        $normalizedSecondReligion = strtolower($secondReligion ?? '');

        return $normalizedFirstReligion === $normalizedSecondReligion
            || ($firstReligion !== null
                && $secondReligion !== null
                && (str_contains($normalizedFirstReligion, $normalizedSecondReligion)
                    || str_contains($normalizedSecondReligion, $normalizedFirstReligion)));
    }

    protected function casts(): array
    {
        return [
            'is_paid' => 'boolean',
            'requires_approval' => 'boolean',
            'status' => 'integer',
            'religion' => 'string',
        ];
    }

    protected function requiresAttachment(): Attribute
    {
        return Attribute::make(
            get: function ($value): bool {
                if ($value !== null) {
                    return (bool) $value;
                }

                if ($this->relationLoaded('policies')) {
                    return $this->policies->contains(fn (LeavePolicy $policy): bool => (bool) $policy->requires_attachment);
                }

                return $this->policies()->where('requires_attachment', true)->exists();
            },
        );
    }

    protected function requiresHandover(): Attribute
    {
        return Attribute::make(
            get: function ($value): bool {
                if ($value !== null) {
                    return (bool) $value;
                }

                if ($this->relationLoaded('policies')) {
                    return $this->policies->contains(fn (LeavePolicy $policy): bool => (bool) $policy->requires_handover);
                }

                return $this->policies()->where('requires_handover', true)->exists();
            },
        );
    }

    public function policies(): HasMany
    {
        return $this->hasMany(LeavePolicy::class);
    }

    public function policyForOrganisation(?int $organisationId): ?LeavePolicy
    {
        if ($organisationId === null) {
            return null;
        }

        if ($this->relationLoaded('policies')) {
            return $this->policies->first(
                fn (LeavePolicy $policy): bool => (int) $policy->organisation_id === $organisationId,
            );
        }

        return $this->policies()
            ->where('organisation_id', $organisationId)
            ->first();
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function leaveTemplates(): HasMany
    {
        return $this->hasMany(LeaveTemplate::class);
    }

    public function resolveTemplate(?int $organisationId = null): ?LeaveTemplate
    {
        $query = $this->leaveTemplates()->active();

        if ($organisationId !== null) {
            $organisationTemplate = (clone $query)
                ->where('organisation_id', $organisationId)
                ->orderByDesc('id')
                ->first();

            if ($organisationTemplate !== null) {
                return $organisationTemplate;
            }
        }

        return (clone $query)
            ->whereNull('organisation_id')
            ->orderByDesc('id')
            ->first();
    }
}
