<?php

namespace Database\Seeders;

use App\Models\BenefitType;
use App\Models\Organisation;
use Illuminate\Database\Seeder;
use RuntimeException;

class BenefitTypeSeeder extends Seeder
{
    /**
     * @var list<array{name: string, code: string, required_document: string}>
     */
    private const BENEFIT_TYPES = [
        [
            'name' => 'Medical Reimbursement',
            'code' => 'MEDICAL',
            'required_document' => 'Medical receipt',
        ],
        [
            'name' => 'Employee Wellness Allowance',
            'code' => 'WELLNESS',
            'required_document' => 'Wellness receipt',
        ],
        [
            'name' => 'General Employee Assistance',
            'code' => 'ASSISTANCE',
            'required_document' => 'Supporting document',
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
                        'applies_to' => 'employee',
                        'claim_count' => 1,
                        'minimum_service_year' => 0,
                        'marital_status' => 'any',
                        'allowed_relationships' => [],
                        'status' => 1,
                        'allowed_documents' => [$benefitType['required_document']],
                    ],
                );
            }
        }
    }
}
