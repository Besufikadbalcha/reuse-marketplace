<?php

namespace App\Http\Controllers;

use App\CreateOrderAction;
use App\Http\Requests\StoreOrderRequest;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemStatusHistory;
use App\Models\Product;
use App\Models\SellerReview;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Notifications\OrderCancelledNotification;
use App\Notifications\OrderPlacedNotification;
use App\Notifications\PromotionResumedNotification;
use App\Notifications\PromotionStoppedAfterOrderNotification;
use App\Notifications\SellerItemCompletedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(private readonly CreateOrderAction $createOrder) {}

    public function create(Request $request, Product $product): View|RedirectResponse
    {
        Offer::releaseExpiredHolds();

        $product = $this->publiclyVisibleProduct($product);
        abort_if($product->isOwnedBy($request->user()), 403, __('Sellers cannot buy their own products.'));

        /** @var User $buyer */
        $buyer = $request->user();
        $offer = null;
        $checkoutAmountMinor = (int) $product->price_minor;
        $offerId = $request->query('offer_id');

        if ($offerId !== null) {
            if (! is_numeric($offerId) || (int) $offerId <= 0) {
                return redirect()->route('products.show', $product->slug)
                    ->with('error', __('This offer is no longer available for checkout.'));
            }

            $offer = Offer::query()
                ->whereKey((int) $offerId)
                ->where('buyer_id', $buyer->id)
                ->where('product_id', $product->id)
                ->first();

            if (! $offer?->isCheckoutReadyFor($buyer) || $product->reservation_token !== $offer->checkout_hold_token) {
                return redirect()->route('products.show', $product->slug)
                    ->with('error', __('This offer is no longer available for checkout.'));
            }

            $checkoutAmountMinor = (int) $offer->amount_minor;
        }

        if ($offer === null && ! Product::query()->availableForPurchase()->whereKey($product->id)->exists()) {
            return redirect()->route('products.show', $product->slug)->with('error', __('This item is no longer available.'));
        }

        return view('checkout.create', [
            'product' => $product,
            'offer' => $offer,
            'checkoutAmountMinor' => $checkoutAmountMinor,
            'idempotencyKey' => (string) Str::uuid(),
            'fulfillmentMethods' => [
                Order::FULFILLMENT_PICKUP => __('Pickup'),
                Order::FULFILLMENT_CASH_ON_DELIVERY => __('Cash on delivery'),
            ],
            'defaultFulfillmentMethod' => Order::FULFILLMENT_PICKUP,
        ]);
    }

    public function store(StoreOrderRequest $request, Product $product): RedirectResponse
    {
        /** @var User $buyer */
        $buyer = $request->user();
        $validated = $request->safe()->only([
            'idempotency_key',
            'offer_id',
            'fulfillment_method',
            'contact_name',
            'contact_phone',
            'delivery_address',
        ]);
        $product = $this->publiclyVisibleProduct($product);
        abort_if($product->isOwnedBy($buyer), 403, __('Sellers cannot buy their own products.'));

        $hasReplay = Order::query()
            ->where('buyer_id', $buyer->id)
            ->where('idempotency_key', $validated['idempotency_key'])
            ->exists();

        if (! $hasReplay
            && ($validated['offer_id'] ?? null) === null
            && ! Product::query()->availableForPurchase()->whereKey($product->id)->exists()) {
            return redirect()->route('products.show', $product->slug)->with('error', __('This item is no longer available.'));
        }

        $result = $this->createOrder->handle($buyer, $product, $validated);
        $order = $result['order'];

        if (! $result['replay']) {
            $buyer->notify(new OrderPlacedNotification($order));
            $order->load('items.product.seller');
            foreach ($order->items as $item) {
                $item->product->seller?->notify(new NewOrderNotification($order, $item));
            }
            if ($result['stoppedPromotion'] !== null) {
                $result['stoppedPromotion']->seller?->notify(new PromotionStoppedAfterOrderNotification($result['stoppedPromotion'], $order));
            }
        }

        $response = redirect()->route('orders.show', $order)
            ->with('status', $result['replay'] ? __('This order was already placed.') : __('Order placed successfully.'));

        if (! $result['replay']) {
            $response->with('status_key', 'order_placed');
        }

        return $response;
    }

    public function index(Request $request): View
    {
        $buyer = $request->user();
        $orders = Order::query()
            ->whereBelongsTo($buyer, 'buyer')
            ->where(function (Builder $query): void {
                $query->where('status', '!=', Order::STATUS_CANCELLED)
                    ->orWhereHas('items', fn (Builder $itemQuery): Builder => $itemQuery->where('fulfillment_status', OrderItem::FULFILLMENT_REJECTED));
            })
            ->with(['items.product', 'items.statusHistories'])
            ->latest()
            ->orderByDesc('id')
            ->paginate(10);

        $emptyMessage = __('You have not placed any orders yet.');
        $hiddenCancelled = Order::query()
            ->whereBelongsTo($buyer, 'buyer')
            ->where('status', Order::STATUS_CANCELLED)
            ->whereDoesntHave('items', fn (Builder $itemQuery): Builder => $itemQuery->where('fulfillment_status', OrderItem::FULFILLMENT_REJECTED))
            ->exists();
        if ($orders->isEmpty() && $hiddenCancelled) {
            $emptyMessage = __('No active orders to show. Cancelled orders are hidden from this list.');
        }

        return view('orders.index', ['orders' => $orders, 'emptyMessage' => $emptyMessage]);
    }

    public function show(Request $request, Order $order): View
    {
        $order = $this->ownedOrder($request, $order);
        $order->loadMissing(['items.product.seller', 'items.statusHistories.actor']);

        $order->items->each(fn (OrderItem $item) => $item->setRelation('order', $order));

        $reviewableItemIds = $order->items
            ->filter(fn (OrderItem $item): bool => $item->canBeReviewedBy($request->user(), $order))
            ->pluck('id')
            ->map(fn (mixed $itemId): int => (int) $itemId)
            ->all();

        $reviewIdsByItem = SellerReview::query()
            ->where('buyer_id', $request->user()->id)
            ->whereIn('order_item_id', $order->items->pluck('id')->all())
            ->get(['id', 'order_item_id'])
            ->mapWithKeys(fn (SellerReview $review): array => [
                (int) $review->order_item_id => (int) $review->id,
            ])
            ->all();

        return view('orders.show', [
            'order' => $order,
            'reviewableItemIds' => $reviewableItemIds,
            'reviewIdsByItem' => $reviewIdsByItem,
        ]);
    }

    public function confirmReceived(Request $request, Order $order, OrderItem $orderItem): RedirectResponse
    {
        $ownedOrder = $this->ownedOrder($request, $order);
        abort_unless($orderItem->order_id === $ownedOrder->id, 404);
        abort_if($ownedOrder->status === Order::STATUS_CANCELLED, 409, __('Cancelled orders cannot be changed.'));

        $completedItem = null;

        DB::transaction(function () use ($request, $ownedOrder, $orderItem, &$completedItem): void {
            $lockedOrder = Order::query()->whereKey($ownedOrder->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedOrder->status === Order::STATUS_CANCELLED, 409, __('Cancelled orders cannot be changed.'));

            $item = OrderItem::query()->whereKey($orderItem->id)->where('order_id', $ownedOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($item->canBuyerConfirmReceived(), 409, __('This item is not waiting for your confirmation.'));

            $from = $item->fulfillmentStatus();
            $item->forceFill([
                'fulfillment_status' => OrderItem::FULFILLMENT_COMPLETED,
                'buyer_confirmed_received_at' => now(),
                'buyer_disputed_at' => null,
                'buyer_dispute_reason' => null,
            ])->save();

            OrderItemStatusHistory::create([
                'order_id' => $ownedOrder->id,
                'order_item_id' => $item->id,
                'actor_id' => $request->user()->id,
                'actor_role' => 'buyer',
                'from_status' => $from,
                'to_status' => OrderItem::FULFILLMENT_COMPLETED,
                'note' => __('Buyer confirmed receipt. Order completed.'),
                'metadata' => [
                    'seller_cash_received_at' => optional($item->seller_cash_received_at)?->toIso8601String(),
                    'buyer_confirmed_received_at' => optional($item->buyer_confirmed_received_at)?->toIso8601String(),
                ],
            ]);

            $ownedOrder->refreshAggregateStatus();
            $completedItem = $item;
        }, attempts: 3);

        $completedItem->product?->seller?->notify(new SellerItemCompletedNotification($ownedOrder, $completedItem, 'seller'));

        $message = $ownedOrder->fresh()->status === Order::STATUS_COMPLETED
            ? __('Receipt confirmed. Your order is complete.')
            : __('Receipt confirmed. This item is complete.');

        return redirect()->route('orders.show', $ownedOrder)->with('status', $message);
    }

    public function reportProblem(Request $request, Order $order, OrderItem $orderItem): RedirectResponse
    {
        $ownedOrder = $this->ownedOrder($request, $order);
        abort_unless($orderItem->order_id === $ownedOrder->id, 404);
        abort_if($ownedOrder->status === Order::STATUS_CANCELLED, 409, __('Cancelled orders cannot be changed.'));

        $reason = trim((string) $request->string('reason'));
        throw_if($reason === '' || mb_strlen($reason) > 1000, ValidationException::withMessages(['reason' => __('Please describe the problem before submitting.')]));

        DB::transaction(function () use ($request, $ownedOrder, $orderItem, $reason): void {
            $lockedOrder = Order::query()->whereKey($ownedOrder->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedOrder->status === Order::STATUS_CANCELLED, 409, __('Cancelled orders cannot be changed.'));

            $item = OrderItem::query()->whereKey($orderItem->id)->where('order_id', $ownedOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($item->canBuyerReportProblem(), 409, __('This item cannot be reported right now.'));

            $from = $item->fulfillmentStatus();
            $item->forceFill([
                'fulfillment_status' => OrderItem::FULFILLMENT_DISPUTED,
                'buyer_disputed_at' => now(),
                'buyer_dispute_reason' => $reason,
            ])->save();

            OrderItemStatusHistory::create([
                'order_id' => $ownedOrder->id,
                'order_item_id' => $item->id,
                'actor_id' => $request->user()->id,
                'actor_role' => 'buyer',
                'from_status' => $from,
                'to_status' => OrderItem::FULFILLMENT_DISPUTED,
                'note' => $reason,
            ]);

            $ownedOrder->refreshAggregateStatus();
        }, attempts: 3);

        return redirect()->route('orders.show', $ownedOrder)->with('status', __('Your problem report was submitted. An admin can review it.'));
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $ownedOrder = $this->ownedOrder($request, $order);
        $restoredPromotions = [];

        DB::transaction(function () use ($ownedOrder, &$restoredPromotions, $request): void {
            $lockedOrder = Order::query()
                ->whereKey($ownedOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== Order::STATUS_PENDING) {
                abort(409, __('Only pending orders can be cancelled.'));
            }

            $items = OrderItem::query()
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->get();

            $lockedOrder->forceFill(['status' => Order::STATUS_CANCELLED])->save();

            if ($items->isEmpty()) {
                Product::query()
                    ->where('reservation_token', $lockedOrder->order_number)
                    ->update(['reservation_token' => null]);

                return;
            }

            $restoredPromotionIds = [];

            foreach ($items as $orderItem) {
                $restoredPromotion = $lockedOrder->releaseReservationForItem($orderItem);

                if ($restoredPromotion !== null && ! in_array($restoredPromotion->id, $restoredPromotionIds, true)) {
                    $restoredPromotionIds[] = $restoredPromotion->id;
                    $restoredPromotions[] = $restoredPromotion;
                }

                $fromStatus = $orderItem->fulfillmentStatus();
                if ($fromStatus === OrderItem::FULFILLMENT_REJECTED) {
                    continue;
                }

                OrderItemStatusHistory::create([
                    'order_id' => $lockedOrder->id,
                    'order_item_id' => $orderItem->id,
                    'actor_id' => $request->user()->id,
                    'actor_role' => 'buyer',
                    'from_status' => $fromStatus,
                    'to_status' => $fromStatus,
                    'note' => __('Order cancelled by buyer.'),
                ]);
            }
        }, attempts: 3);

        $request->user()->notify(new OrderCancelledNotification($ownedOrder));
        foreach ($restoredPromotions as $restoredPromotion) {
            $restoredPromotion->seller?->notify(new PromotionResumedNotification($restoredPromotion));
        }

        return redirect()->route('orders.show', $ownedOrder)->with('status', __('Order cancelled.'))->with('status_key', 'order_cancelled');
    }

    private function publiclyVisibleProduct(Product $product): Product
    {
        return Product::query()->publiclyVisible()->whereKey($product->id)->firstOrFail();
    }

    private function ownedOrder(Request $request, Order $order): Order
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);

        return $order->loadMissing('items');
    }
}
