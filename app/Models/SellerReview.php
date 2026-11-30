<?php

namespace App\Models;

use Database\Factories\SellerReviewFactory;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['seller_id', 'buyer_id', 'order_item_id', 'rating', 'body'])]
class SellerReview extends Model
{
    /** @use HasFactory<SellerReviewFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'seller_id' => 'integer',
            'buyer_id' => 'integer',
            'order_item_id' => 'integer',
            'rating' => 'integer',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    #[Scope]
    protected function forSeller(Builder $query, User $seller): Builder
    {
        return $query->where('seller_id', $seller->id);
    }

    #[Scope]
    protected function verifiedForSeller(Builder $query, User $seller): Builder
    {
        static::applyVerifiedReviewConstraints($query);

        return $query->where('seller_reviews.seller_id', $seller->id);
    }

    /**
     * @param  array<int, int>  $sellerIds
     */
    #[Scope]
    protected function verifiedForSellerIds(Builder $query, array $sellerIds): Builder
    {
        static::applyVerifiedReviewConstraints($query);

        return $query->whereIn('seller_reviews.seller_id', $sellerIds);
    }

    public static function applyVerifiedReviewConstraints(Builder $query): Builder
    {
        $query->join('order_items', 'order_items.id', '=', 'seller_reviews.order_item_id');

        OrderItem::applyVerifiedTransactionConstraints($query);

        return $query->whereColumn('seller_reviews.seller_id', '=', 'products.seller_id');
    }

    public function isOwnedBy(?Authenticatable $user): bool
    {
        return $user !== null && (int) $this->buyer_id === (int) $user->getAuthIdentifier();
    }
}
