<?php

namespace Database\Seeders;

use App\Models\BenefitType;
use App\Models\Organisation;
use Illuminate\Database\Seeder;

class ServiceAnniversaryGiftBenefitTypeSeeder extends Seeder
{
    public function run(): void
    {
        $organisations = Organisation::query()->where('status', 1)->orderBy('id')->get(['id']);

        foreach ($organisations as $organisation) {
            if (BenefitType::query()->where('organisation_id', $organisation->id)
                ->whereRaw('UPPER(TRIM(name)) = ?', ['SERVICE ANNIVERSARY GIFT'])->exists()) {
                continue;
            }

            BenefitType::query()->firstOrCreate(
                ['code' => 'ALL-SERVICE-ANNIVERSARY-GIFT-'.$organisation->id],
                [
                    'organisation_id' => $organisation->id,
                    'name' => 'Service Anniversary Gift',
                    'applies_to' => 'employee',
                    'claim_count' => 1,
                    'minimum_service_year' => 0,
                    'marital_status' => 'any',
                    'allowed_relationships' => [],
                    'status' => 1,
                    'allowed_documents' => ['Supporting document'],
                ],
            );
        }
    }
}
