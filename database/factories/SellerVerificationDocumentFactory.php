<?php

namespace Database\Factories;

use App\Models\SellerVerification;
use App\Models\SellerVerificationDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SellerVerificationDocument>
 */
class SellerVerificationDocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'seller_verification_id' => SellerVerification::factory(),
            'document_type' => 'business_licence',
            'private_path' => function (array $attributes): string {
                return 'seller-verifications/'.$attributes['seller_verification_id'].'/'.fake()->uuid().'.pdf';
            },
            'original_name' => 'business-licence.pdf',
        ];
    }
}
