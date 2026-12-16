<?php

namespace Database\Seeders;

use App\Models\BenefitType;
use App\Models\Organisation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DependentBenefitRelationshipsSeeder extends Seeder
{
    private const BENEFIT_CODES = [
        'AIR-TICKET-DEPENDENTS',
        'EDUCATION-ALLOWANCE',
        'MARRIAGE-ALLOWANCE',
        'COMPASSIONATE-TICKET-ALLOWANCE',
        'CHILD-BIRTH-ALLOWANCE',
        'MEDICAL-INSURANCE-DEPENDENT',
    ];

    private const RELATIONSHIPS = ['son', 'daughter', 'children', 'family'];

    public function run(): void
    {
        foreach (Organisation::query()->lazyById(100, 'id') as $organisation) {
            $codes = array_map(fn (string $code): string => 'ALL-'.$code.'-'.$organisation->id, self::BENEFIT_CODES);
            $benefitTypes = BenefitType::query()
                ->where('organisation_id', $organisation->id)
                ->where('applies_to', 'dependent')
                ->whereIn('code', $codes)
                ->get();

            foreach ($benefitTypes as $benefitType) {
                $relationships = $benefitType->allowed_relationships ?? [];
                $normalized = array_map(fn (string $value): string => Str::lower(trim($value)), $relationships);
                $missing = array_values(array_diff(self::RELATIONSHIPS, $normalized));

                if ($missing !== []) {
                    $benefitType->update(['allowed_relationships' => [...$relationships, ...$missing]]);
                }
            }
        }
    }
}
