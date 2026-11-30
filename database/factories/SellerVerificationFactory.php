<?php

namespace Database\Factories;

use App\Models\SellerVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SellerVerification>
 */
class SellerVerificationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'seller_id' => User::factory(),
            'status' => SellerVerification::STATUS_UNVERIFIED,
            'submitted_at' => null,
            'reviewed_at' => null,
            'reviewed_by' => null,
            'rejection_reason' => null,
            'metadata' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SellerVerification::STATUS_PENDING,
            'submitted_at' => now(),
            'reviewed_at' => null,
            'reviewed_by' => null,
            'rejection_reason' => null,
        ]);
    }

    public function verifiedBusiness(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SellerVerification::STATUS_VERIFIED,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now(),
            'reviewed_by' => User::factory(),
            'rejection_reason' => null,
        ]);
    }

    public function rejectedApplication(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SellerVerification::STATUS_REJECTED,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now(),
            'reviewed_by' => User::factory(),
            'rejection_reason' => fake()->sentence(),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SellerVerification::STATUS_SUSPENDED,
            'submitted_at' => now()->subDays(2),
            'reviewed_at' => now(),
            'reviewed_by' => User::factory(),
            'rejection_reason' => fake()->sentence(),
        ]);
    }
}
