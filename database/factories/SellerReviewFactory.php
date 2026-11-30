<?php

namespace Database\Factories;

use App\Models\OrderItem;
use App\Models\SellerReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SellerReview>
 */
class SellerReviewFactory extends Factory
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
            'buyer_id' => User::factory(),
            'order_item_id' => OrderItem::factory()->completedForSeller(),
            'rating' => 5,
            'body' => fake()->sentence(),
        ];
    }
}
