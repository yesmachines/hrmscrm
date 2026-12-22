<?php

namespace Database\Seeders;

use App\Models\BenefitType;
use App\Models\Organisation;
use Illuminate\Database\Seeder;
use RuntimeException;

class BenefitTypeSeeder extends Seeder
{
    /**
     * @var list<array{
     *     name: string,
     *     code: string,
     *     applies_to: 'employee'|'dependent',
     *     minimum_service_year: int,
     *     allowed_relationships: list<string>
     * }>
     */
    private const BENEFIT_TYPES = [
        [
            'name' => 'Air Ticket Allowance Self',
            'code' => 'AIR-TICKET-SELF',
            'applies_to' => 'employee',
            'minimum_service_year' => 0,
            'allowed_relationships' => [],
        ],
        [
            'name' => 'Medical Insurance Self',
            'code' => 'MEDICAL-INSURANCE-SELF',
            'applies_to' => 'employee',
            'minimum_service_year' => 0,
            'allowed_relationships' => [],
        ],
        [
            'name' => 'Birthday Voucher',
            'code' => 'BIRTHDAY-VOUCHER',
            'applies_to' => 'employee',
            'minimum_service_year' => 0,
            'allowed_relationships' => [],
        ],
        [
            'name' => 'Air Ticket Allowance Dependents',
            'code' => 'AIR-TICKET-DEPENDENTS',
            'applies_to' => 'dependent',
            'minimum_service_year' => 1,
            'allowed_relationships' => ['child', 'wife', 'father', 'mother'],
        ],
        [
            'name' => 'Education Allowance',
            'code' => 'EDUCATION-ALLOWANCE',
            'applies_to' => 'dependent',
            'minimum_service_year' => 1,
            'allowed_relationships' => ['child', 'wife', 'father', 'mother'],
        ],
        [
            'name' => 'Marriage Allowance',
            'code' => 'MARRIAGE-ALLOWANCE',
            'applies_to' => 'dependent',
            'minimum_service_year' => 1,
            'allowed_relationships' => ['child', 'wife', 'father', 'mother'],
        ],
        [
            'name' => 'Compassionate Ticket Allowance',
            'code' => 'COMPASSIONATE-TICKET-ALLOWANCE',
            'applies_to' => 'dependent',
            'minimum_service_year' => 1,
            'allowed_relationships' => ['child', 'wife', 'father', 'mother'],
        ],
        [
            'name' => 'Child Birth Allowance',
            'code' => 'CHILD-BIRTH-ALLOWANCE',
            'applies_to' => 'dependent',
            'minimum_service_year' => 1,
            'allowed_relationships' => ['child', 'wife', 'father', 'mother'],
        ],
        [
            'name' => 'Medical Insurance for 1 Dependent',
            'code' => 'MEDICAL-INSURANCE-DEPENDENT',
            'applies_to' => 'dependent',
            'minimum_service_year' => 1,
            'allowed_relationships' => ['child', 'wife', 'father', 'mother'],
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $organisations = Organisation::query()->orderBy('id')->get(['id']);

        if ($organisations->isEmpty()) {
            throw new RuntimeException('Seed organisations before seeding benefit types.');
        }

        foreach ($organisations as $organisation) {
            foreach (self::BENEFIT_TYPES as $benefitType) {
                BenefitType::query()->firstOrCreate(
                    ['code' => 'ALL-'.$benefitType['code'].'-'.$organisation->id],
                    [
                        'organisation_id' => $organisation->id,
                        'name' => $benefitType['name'],
                        'applies_to' => $benefitType['applies_to'],
                        'claim_count' => 1,
                        'minimum_service_year' => $benefitType['minimum_service_year'],
                        'marital_status' => 'any',
                        'allowed_relationships' => $benefitType['allowed_relationships'],
                        'status' => 1,
                        'allowed_documents' => ['Supporting document'],
                    ],
                );
            }

            $this->removeUnusedPlaceholderBenefits($organisation);
        }

        $this->call(ServiceAnniversaryGiftBenefitTypeSeeder::class);
        $this->call(WillingToWorkAllowanceBenefitTypeSeeder::class);
        $this->call(MedicalInsuranceSelfBenefitTypeSeeder::class);
        $this->call(DependentBenefitRelationshipsSeeder::class);
    }

    private function removeUnusedPlaceholderBenefits(Organisation $organisation): void
    {
        foreach (['MEDICAL', 'WELLNESS', 'ASSISTANCE'] as $legacyCode) {
            $benefitType = BenefitType::query()
                ->where('code', 'ALL-'.$legacyCode.'-'.$organisation->id)
                ->first();

            if ($benefitType === null) {
                continue;
            }

            if ($benefitType->requests()->exists()) {
                $benefitType->update(['status' => 0]);

                continue;
            }

            $benefitType->delete();
        }
    }
}
