<?php

namespace Database\Factories;

use App\Models\SellerVerification;
use App\Models\SellerVerificationSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SellerVerificationSubmission>
 */
class SellerVerificationSubmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'seller_verification_id' => SellerVerification::factory(),
            'status' => SellerVerificationSubmission::STATUS_PENDING,
            'submitted_at' => now(),
            'reviewed_at' => null,
            'reviewed_by' => null,
            'rejection_reason' => null,
        ];
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SellerVerificationSubmission::STATUS_REJECTED,
            'reviewed_at' => now(),
            'reviewed_by' => User::factory(),
            'rejection_reason' => fake()->sentence(),
        ]);
    }
}
