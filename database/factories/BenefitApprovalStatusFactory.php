<?php

namespace Database\Factories;

use App\Models\BenefitApprovalStatus;
use App\Models\BenefitRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BenefitApprovalStatus>
 */
class BenefitApprovalStatusFactory extends Factory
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
            'done_by' => 1,
            'done_on' => now(),
            'comments' => null,
            'status' => 'submitted',
        ];
    }
}
