<?php

namespace Database\Factories;

use App\Models\BenefitType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BenefitType>
 */
class BenefitTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organisation_id' => 1,
            'name' => fake()->unique()->words(2, true),
            'code' => strtoupper(fake()->unique()->bothify('BEN-####')),
            'applies_to' => 'employee',
            'claim_count' => 1,
            'minimum_service_year' => 0,
            'marital_status' => 'any',
            'allowed_relationships' => [],
            'status' => 1,
            'allowed_documents' => ['passport'],
            'claim_form_file' => null,
        ];
    }
}
