<?php

namespace Database\Factories;

use App\Models\BusinessStorefront;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessStorefront>
 */
class BusinessStorefrontFactory extends Factory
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
            'business_name' => fake()->company(),
            'description' => fake()->sentence(),
            'city_region' => 'Addis Ababa',
            'logo_path' => null,
        ];
    }
}
