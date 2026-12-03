<?php

namespace Database\Factories;

use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BenefitDocument>
 */
class BenefitDocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'benefit_request_id' => BenefitRequest::factory(),
            'document_name' => 'passport',
            'document_file' => 'benefits/example/passport.pdf',
            'status' => 'submitted',
            'expiry_date' => null,
        ];
    }
}
