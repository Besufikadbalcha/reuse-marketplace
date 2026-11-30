<?php

namespace Database\Factories;

use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Offer>
 */
class OfferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'buyer_id' => User::factory(),
            'seller_id' => User::factory(),
            'product_id' => Product::factory(),
            'author_id' => fn (array $attributes): int => (int) $attributes['buyer_id'],
            'recipient_id' => fn (array $attributes): int => (int) $attributes['seller_id'],
            'parent_offer_id' => null,
            'amount_minor' => fake()->numberBetween(1000, 10000),
            'message' => null,
            'status' => Offer::STATUS_PENDING,
            'checkout_hold_token' => null,
            'accepted_order_id' => null,
            'expires_at' => now()->addDays(Offer::NEGOTIATION_DAYS),
            'accepted_at' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Offer::STATUS_PENDING,
            'author_id' => fn (array $attributes): int => (int) $attributes['buyer_id'],
            'recipient_id' => fn (array $attributes): int => (int) $attributes['seller_id'],
            'checkout_hold_token' => null,
            'accepted_at' => null,
        ]);
    }

    public function countered(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Offer::STATUS_COUNTERED,
            'author_id' => fn (array $attributes): int => (int) $attributes['buyer_id'],
            'recipient_id' => fn (array $attributes): int => (int) $attributes['seller_id'],
            'checkout_hold_token' => null,
            'accepted_at' => null,
        ]);
    }

    public function awaitingBuyer(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Offer::STATUS_AWAITING_BUYER,
            'author_id' => fn (array $attributes): int => (int) $attributes['seller_id'],
            'recipient_id' => fn (array $attributes): int => (int) $attributes['buyer_id'],
            'checkout_hold_token' => null,
            'accepted_at' => null,
        ]);
    }

    public function accepted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Offer::STATUS_ACCEPTED,
            'author_id' => fn (array $attributes): int => (int) $attributes['seller_id'],
            'recipient_id' => fn (array $attributes): int => (int) $attributes['buyer_id'],
            'checkout_hold_token' => 'OFFER-'.Str::upper(Str::random(12)),
            'expires_at' => now()->addMinutes(Offer::HOLD_MINUTES),
            'accepted_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Offer::STATUS_REJECTED,
            'checkout_hold_token' => null,
            'accepted_at' => null,
        ]);
    }

    public function withdrawn(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Offer::STATUS_WITHDRAWN,
            'checkout_hold_token' => null,
            'accepted_at' => null,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Offer::STATUS_EXPIRED,
            'expires_at' => now()->subMinute(),
            'checkout_hold_token' => null,
            'accepted_at' => null,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Offer::STATUS_CLOSED,
            'checkout_hold_token' => null,
            'accepted_at' => null,
        ]);
    }
}
