<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

#[Fillable(['name', 'email', 'password', 'archived_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const BADGE_VERIFIED = 'verified';

    public const BADGE_TRUSTED = 'trusted';

    public const BADGE_TOP_RATED = 'top_rated';

    public const BADGES = [self::BADGE_VERIFIED, self::BADGE_TRUSTED, self::BADGE_TOP_RATED];

    private const VERIFIED_MIN_TRANSACTIONS = 1;

    private const TRUSTED_MIN_TRANSACTIONS = 10;

    private const TRUSTED_MIN_REVIEWS = 5;

    private const TRUSTED_MIN_RATING = 4.5;

    private const TOP_RATED_MIN_REVIEWS = 20;

    private const TOP_RATED_MIN_RATING = 4.8;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'seller_id');
    }

    public function completedTradeItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'product_id', 'id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'buyer_id');
    }

    public function sellerArchiveEvents(): HasMany
    {
        return $this->hasMany(SellerArchiveEvent::class, 'seller_id');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class, 'user_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    public function sellerReviews(): HasMany
    {
        return $this->hasMany(SellerReview::class, 'seller_id');
    }

    public function businessStorefront(): HasOne
    {
        return $this->hasOne(BusinessStorefront::class, 'seller_id');
    }

    public function sellerVerification(): HasOne
    {
        return $this->hasOne(SellerVerification::class, 'seller_id');
    }

    public function averageSellerRating(): ?float
    {
        $average = $this->sellerReviews()->avg('rating');

        return $average === null ? null : (float) $average;
    }

    public function sellerReviewsCount(): int
    {
        return (int) $this->sellerReviews()->count();
    }

    public function verifiedCompletedTradesCount(): int
    {
        return (int) OrderItem::query()
            ->verifiedForSeller($this)
            ->count();
    }

    public function trustBadges(): array
    {
        return static::trustBadgesForSellers(collect([$this]))[$this->id] ?? [];
    }

    public static function trustBadgesForSellers(Collection $sellers): array
    {
        $sellerIds = $sellers->pluck('id')
            ->map(fn (mixed $sellerId): int => (int) $sellerId)
            ->unique()
            ->values()
            ->all();

        if ($sellerIds === []) {
            return [];
        }

        $verifiedCounts = OrderItem::query()
            ->verifiedForSellerIds($sellerIds)
            ->selectRaw('products.seller_id as seller_id, count(*) as verified_count')
            ->groupBy('products.seller_id')
            ->pluck('verified_count', 'seller_id')
            ->map(fn (mixed $count): int => (int) $count);

        $reviewStats = SellerReview::query()
            ->verifiedForSellerIds($sellerIds)
            ->selectRaw(
                'seller_reviews.seller_id as seller_id, '
                .'count(distinct seller_reviews.id) as review_count, '
                .'avg(seller_reviews.rating) as average_rating',
            )
            ->groupBy('seller_reviews.seller_id')
            ->get()
            ->keyBy(fn (object $row): int => (int) $row->seller_id);

        $badges = [];

        foreach ($sellerIds as $sellerId) {
            $reviewStatsRow = $reviewStats->get($sellerId);
            $verifiedCount = (int) ($verifiedCounts[$sellerId] ?? 0);
            $reviewCount = (int) ($reviewStatsRow?->review_count ?? 0);
            $averageRating = $reviewStatsRow?->average_rating === null
                ? 0.0
                : (float) $reviewStatsRow->average_rating;
            $progress = static::badgeProgress($verifiedCount, $reviewCount, $averageRating);
            $sellerBadges = [];

            foreach (self::BADGES as $badge) {
                if ($progress[$badge]['earned']) {
                    $sellerBadges[] = $badge;
                }
            }

            $badges[$sellerId] = $sellerBadges;
        }

        return $badges;
    }

    /**
     * @return array<string, array{earned: bool, requirements: array{transactions: int, reviews: int, rating: float}, met: array{transactions: bool, reviews: bool, rating: bool}, remaining: array{transactions: int, reviews: int}}>
     */
    public static function badgeProgress(int $verifiedCount, int $reviewCount, float $averageRating): array
    {
        $requirements = [
            self::BADGE_VERIFIED => [
                'transactions' => self::VERIFIED_MIN_TRANSACTIONS,
                'reviews' => 0,
                'rating' => 0.0,
            ],
            self::BADGE_TRUSTED => [
                'transactions' => self::TRUSTED_MIN_TRANSACTIONS,
                'reviews' => self::TRUSTED_MIN_REVIEWS,
                'rating' => self::TRUSTED_MIN_RATING,
            ],
            self::BADGE_TOP_RATED => [
                'transactions' => 0,
                'reviews' => self::TOP_RATED_MIN_REVIEWS,
                'rating' => self::TOP_RATED_MIN_RATING,
            ],
        ];

        $progress = [];

        foreach ($requirements as $badge => $requirement) {
            $met = [
                'transactions' => $verifiedCount >= $requirement['transactions'],
                'reviews' => $reviewCount >= $requirement['reviews'],
                'rating' => $averageRating >= $requirement['rating'],
            ];

            $progress[$badge] = [
                'earned' => $met['transactions'] && $met['reviews'] && $met['rating'],
                'requirements' => $requirement,
                'met' => $met,
                'remaining' => [
                    'transactions' => max(0, $requirement['transactions'] - $verifiedCount),
                    'reviews' => max(0, $requirement['reviews'] - $reviewCount),
                ],
            ];
        }

        return $progress;
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isActiveAdmin(): bool
    {
        return $this->isAdmin() && ! $this->isArchived();
    }

    public function isVerifiedBusiness(): bool
    {
        return $this->sellerVerification?->isVerifiedBusiness() ?? false;
    }

    public function completedTradesCount(): int
    {
        return (int) OrderItem::query()
            ->where('fulfillment_status', OrderItem::FULFILLMENT_COMPLETED)
            ->whereHas('product', fn (Builder $query): Builder => $query->where('seller_id', $this->id))
            ->whereHas('order', fn (Builder $query): Builder => $query->where('status', '!=', Order::STATUS_CANCELLED))
            ->count();
    }

    public function activeApprovedListingsCount(): int
    {
        return (int) $this->products()->availableForPurchase()->count();
    }

    public function publicCityRegion(): ?string
    {
        foreach (['city', 'region', 'city_region', 'location'] as $attribute) {
            $value = $this->getAttribute($attribute);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    public function profileImageUrl(): ?string
    {
        foreach (['profile_image_url', 'avatar_url', 'profile_photo_url'] as $attribute) {
            $value = $this->getAttribute($attribute);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Scope]
    protected function activeAdmins(Builder $query): Builder
    {
        return $query->where('is_admin', true)->whereNull('archived_at');
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }
}
