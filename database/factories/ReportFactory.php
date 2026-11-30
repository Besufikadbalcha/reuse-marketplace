<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reporter_id' => User::factory(),
            'product_id' => Product::factory()->for(Category::factory(), 'category')->approved(),
            'reported_user_id' => null,
            'reason' => Report::REASON_OTHER,
            'explanation' => fake()->sentence(),
            'status' => Report::STATUS_OPEN,
            'resolution' => null,
            'review_note' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'open_token' => function (array $attributes): string {
                return $attributes['product_id'] !== null
                    ? 'product:'.$attributes['product_id']
                    : 'seller:'.$attributes['reported_user_id'];
            },
        ];
    }

    public function reviewed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Report::STATUS_REVIEWED,
            'resolution' => Report::RESOLUTION_REVIEWED,
            'reviewed_at' => now(),
            'reviewed_by' => User::factory(),
            'open_token' => null,
        ]);
    }

    public function forSeller(): static
    {
        return $this->state(fn (array $attributes): array => [
            'product_id' => null,
            'reported_user_id' => User::factory(),
        ]);
    }
}
