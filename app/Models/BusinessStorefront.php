<?php

namespace App\Models;

use Database\Factories\BusinessStorefrontFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['seller_id', 'business_name', 'description', 'city_region', 'logo_path'])]
class BusinessStorefront extends Model
{
    public const LOGO_PATH_PREFIX = 'seller-storefront-logos/';

    /** @use HasFactory<BusinessStorefrontFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'seller_id' => 'integer',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function isLogoServableForSeller(int $sellerId): bool
    {
        if ($this->seller_id !== $sellerId || ! is_string($this->logo_path) || $this->logo_path === '') {
            return false;
        }

        $pattern = '/^'.preg_quote(self::LOGO_PATH_PREFIX, '/').$sellerId.'\/[A-Za-z0-9_-]{36,64}\.(?:jpeg|jpg|png|webp)$/';

        return preg_match($pattern, $this->logo_path) === 1;
    }
}
