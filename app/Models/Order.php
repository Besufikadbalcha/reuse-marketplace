<?php

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['buyer_id', 'order_number', 'status', 'total_amount_minor', 'fulfillment_method', 'contact_name', 'contact_phone', 'delivery_address', 'idempotency_key'])]
class Order extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const FULFILLMENT_PICKUP = 'pickup';

    public const FULFILLMENT_CASH_ON_DELIVERY = 'cash_on_delivery';

    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected function casts(): array
    {
        return [
            'total_amount_minor' => 'integer',
            'status' => 'string',
            'fulfillment_method' => 'string',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderItemStatusHistory::class)->latest();
    }

    #[Scope]
    protected function forSeller(Builder $query, User $seller): Builder
    {
        return $query->whereHas('items', fn (Builder $itemQuery): Builder => $itemQuery->forSeller($seller));
    }

    #[Scope]
    protected function withSellerItems(Builder $query, User $seller): Builder
    {
        return $query->with([
            'items' => fn (HasMany $itemQuery) => $itemQuery->forSeller($seller)->with(['product', 'statusHistories.actor']),
            'items.statusHistories.actor',
        ]);
    }

    public function formattedCreatedAt(): string
    {
        return Product::formatDate($this->created_at);
    }

    public function formattedTotal(): string
    {
        return Product::formatMoney($this->total_amount_minor);
    }

    public function isPickup(): bool
    {
        return $this->fulfillment_method === self::FULFILLMENT_PICKUP;
    }

    public function isCashOnDelivery(): bool
    {
        return $this->fulfillment_method === self::FULFILLMENT_CASH_ON_DELIVERY;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => __('Pending'),
            self::STATUS_CONFIRMED => __('Confirmed'),
            self::STATUS_COMPLETED => __('Completed'),
            self::STATUS_CANCELLED => __('Cancelled'),
            default => ucfirst((string) $this->status),
        };
    }

    public function fulfillmentLabel(): string
    {
        return match ($this->fulfillment_method) {
            self::FULFILLMENT_PICKUP => __('Pickup'),
            self::FULFILLMENT_CASH_ON_DELIVERY => __('Cash on delivery'),
            default => ucfirst(str_replace('_', ' ', (string) $this->fulfillment_method)),
        };
    }

    public function refreshAggregateStatus(): void
    {
        $this->load('items');

        if ($this->status === self::STATUS_CANCELLED || $this->items->isEmpty()) {
            return;
        }

        $statuses = $this->items->map(fn (OrderItem $item): string => $item->fulfillmentStatus())->unique()->values();
        $activeStatuses = $statuses->reject(fn (string $status): bool => $status === OrderItem::FULFILLMENT_REJECTED)->values();

        $next = self::STATUS_PENDING;
        if ($activeStatuses->isEmpty()) {
            $next = self::STATUS_CANCELLED;
        } elseif ($activeStatuses->every(fn (string $status): bool => $status === OrderItem::FULFILLMENT_COMPLETED)) {
            $next = self::STATUS_COMPLETED;
        } elseif ($activeStatuses->contains(OrderItem::FULFILLMENT_DISPUTED)
            || $activeStatuses->contains(OrderItem::FULFILLMENT_COMPLETED)
            || $activeStatuses->contains(OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION)
            || $activeStatuses->contains(OrderItem::FULFILLMENT_READY_FOR_PICKUP)
            || $activeStatuses->contains(OrderItem::FULFILLMENT_OUT_FOR_DELIVERY)
            || $activeStatuses->contains(OrderItem::FULFILLMENT_CONFIRMED)) {
            $next = self::STATUS_CONFIRMED;
        }

        if ($this->status !== $next) {
            $this->forceFill(['status' => $next])->save();
        }
    }

    public function releaseReservationForItem(OrderItem $orderItem): ?ProductPromotion
    {
        $product = Product::query()->whereKey($orderItem->product_id)->lockForUpdate()->first();
        $promotion = ProductPromotion::query()
            ->forProduct($orderItem->product_id)
            ->stoppedByOrderId((int) $this->id)
            ->lockForUpdate()
            ->first();

        Product::query()
            ->whereKey($orderItem->product_id)
            ->where('reservation_token', $this->order_number)
            ->update(['reservation_token' => null]);

        if ($promotion === null
            || $product === null
            || $promotion->status !== ProductPromotion::STATUS_STOPPED_SOLD
            || ! Product::query()->availableForPurchase()->whereKey($product->id)->exists()) {
            return null;
        }

        $conflict = ProductPromotion::query()->forProduct($product->id)->open()->whereKeyNot($promotion->id)->exists();
        if ($conflict) {
            return null;
        }

        $promotion->restoreAfterOrderAt(now());
        $promotion->save();

        return $promotion;
    }
}
