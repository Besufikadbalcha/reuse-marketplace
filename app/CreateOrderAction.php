<?php

namespace App;

use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemStatusHistory;
use App\Models\Product;
use App\Models\ProductPromotion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CreateOrderAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{order: Order, replay: bool, stoppedPromotion: ?ProductPromotion}
     */
    public function handle(User $buyer, Product $product, array $data): array
    {
        $idempotencyKey = (string) $data['idempotency_key'];
        $offerId = isset($data['offer_id']) ? (int) $data['offer_id'] : null;

        $replay = $this->findReplay($buyer->id, $idempotencyKey, (int) $product->id, $offerId);
        if ($replay !== null) {
            return ['order' => $replay, 'replay' => true, 'stoppedPromotion' => null];
        }

        Offer::releaseExpiredHolds();

        $alreadyPlaced = false;
        $stoppedPromotion = null;

        try {
            $order = DB::transaction(function () use ($buyer, $product, $data, $idempotencyKey, $offerId, &$alreadyPlaced, &$stoppedPromotion): Order {
                $replay = $this->findReplay($buyer->id, $idempotencyKey, (int) $product->id, $offerId);
                if ($replay !== null) {
                    $alreadyPlaced = true;

                    return $replay;
                }

                $offer = null;

                if ($offerId !== null) {
                    if (! Schema::hasTable('offers')) {
                        abort(409, __('This offer is no longer available for checkout.'));
                    }

                    $offer = Offer::query()
                        ->whereKey($offerId)
                        ->where('buyer_id', $buyer->id)
                        ->where('product_id', $product->id)
                        ->lockForUpdate()
                        ->first();

                    if ($offer === null || ! $offer->isCheckoutReadyFor($buyer)) {
                        abort(409, __('This offer is no longer available for checkout.'));
                    }
                }

                $productQuery = $offer === null
                    ? Product::query()->availableForPurchase()
                    : Product::query()->availableForOfferCheckout($offer);

                $availableProduct = $productQuery
                    ->whereKey($product->id)
                    ->lockForUpdate()
                    ->first();

                if ($availableProduct === null) {
                    abort(409, __('This item is no longer available.'));
                }

                $orderNumber = $this->generateOrderNumber();

                if ($offer === null) {
                    $reserved = Product::query()
                        ->availableForPurchase()
                        ->whereKey($availableProduct->id)
                        ->where('title', $availableProduct->title)
                        ->where('price_minor', $availableProduct->price_minor)
                        ->update(['reservation_token' => $orderNumber]);

                    $amountMinor = (int) $availableProduct->price_minor;
                } else {
                    $reserved = Product::query()
                        ->availableForOfferCheckout($offer)
                        ->whereKey($availableProduct->id)
                        ->update(['reservation_token' => $orderNumber]);

                    $amountMinor = (int) $offer->amount_minor;
                }

                if ($reserved !== 1) {
                    abort(409, __('This item is no longer available or its details changed.'));
                }

                $order = Order::create([
                    'buyer_id' => $buyer->id,
                    'order_number' => $orderNumber,
                    'status' => Order::STATUS_PENDING,
                    'total_amount_minor' => $amountMinor,
                    'fulfillment_method' => $data['fulfillment_method'],
                    'contact_name' => $data['fulfillment_method'] === Order::FULFILLMENT_CASH_ON_DELIVERY ? ($data['contact_name'] ?? null) : null,
                    'contact_phone' => $data['fulfillment_method'] === Order::FULFILLMENT_CASH_ON_DELIVERY ? ($data['contact_phone'] ?? null) : null,
                    'delivery_address' => $data['fulfillment_method'] === Order::FULFILLMENT_CASH_ON_DELIVERY ? ($data['delivery_address'] ?? null) : null,
                    'idempotency_key' => $idempotencyKey,
                ]);

                $item = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $availableProduct->id,
                    'product_title' => $availableProduct->title,
                    'price_minor' => $amountMinor,
                    'quantity' => 1,
                    'seller_status' => OrderItem::SELLER_STATUS_PENDING,
                    'fulfillment_status' => OrderItem::FULFILLMENT_PENDING,
                ]);

                OrderItemStatusHistory::create([
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'actor_id' => $buyer->id,
                    'actor_role' => 'buyer',
                    'from_status' => null,
                    'to_status' => OrderItem::FULFILLMENT_PENDING,
                    'note' => __('Order placed.'),
                ]);

                $promotion = ProductPromotion::query()
                    ->forProduct($availableProduct->id)
                    ->active()
                    ->lockForUpdate()
                    ->first();

                if ($promotion !== null) {
                    $promotion->stopForOrderAt((int) $order->id, now());
                    $promotion->save();
                    $stoppedPromotion = $promotion;
                }

                if ($offer !== null) {
                    $offer->forceFill(['accepted_order_id' => $order->id])->save();
                }

                return $order;
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (! $this->isIdempotencyConflict($exception)) {
                throw $exception;
            }

            $replay = $this->findReplay($buyer->id, $idempotencyKey, (int) $product->id, $offerId);
            if ($replay === null) {
                throw $exception;
            }

            $order = $replay;
            $alreadyPlaced = true;
        }

        return ['order' => $order, 'replay' => $alreadyPlaced, 'stoppedPromotion' => $stoppedPromotion];
    }

    private function findReplay(int $buyerId, string $idempotencyKey, int $productId, ?int $offerId): ?Order
    {
        $order = Order::query()
            ->where('buyer_id', $buyerId)
            ->where('idempotency_key', $idempotencyKey)
            ->with('items')
            ->first();

        if ($order === null) {
            return null;
        }

        if ($order->items->first()?->product_id !== $productId) {
            abort(409, __('That checkout key was already used for another order.'));
        }

        if (! Schema::hasTable('offers')) {
            return $offerId === null ? $order : null;
        }

        $offerBackedOrder = Offer::query()->where('accepted_order_id', $order->id)->first();

        if ($offerId === null) {
            if ($offerBackedOrder !== null) {
                abort(409, __('That checkout key was already used for a negotiated order.'));
            }

            return $order;
        }

        if ($offerBackedOrder === null || (int) $offerBackedOrder->id !== $offerId) {
            abort(409, __('That checkout key was already used for a different offer.'));
        }

        return $order;
    }

    private function isIdempotencyConflict(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $sql = (string) $exception->getSql();

        return str_starts_with($sqlState, '23') && str_contains($sql, 'orders') && str_contains($sql, 'idempotency_key');
    }

    private function generateOrderNumber(): string
    {
        do {
            $orderNumber = 'RM-'.Str::upper(Str::random(10));
        } while (Order::query()->where('order_number', $orderNumber)->exists());

        return $orderNumber;
    }
}
