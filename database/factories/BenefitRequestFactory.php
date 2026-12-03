<?php

namespace Database\Factories;

use App\Models\BenefitRequest;
use App\Models\BenefitType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BenefitRequest>
 */
class BenefitRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'benefit_type_id' => BenefitType::factory(),
            'employee_id' => 1,
            'request_no' => 'BEN-'.now()->format('Y').'-'.Str::upper(Str::random(12)),
            'request_date' => now()->toDateString(),
            'remarks' => fake()->sentence(),
            'status' => 'submitted',
            'amount' => null,
            'currency' => null,
            'relationship' => null,
            'is_imported' => false,
            'imported_by' => null,
        ];
    }
}
