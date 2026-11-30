<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSellerReviewRequest;
use App\Http\Requests\UpdateSellerReviewRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SellerReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SellerReviewController extends Controller
{
    public function create(Request $request, Order $order, OrderItem $orderItem): View|RedirectResponse
    {
        $item = $this->authorizeReviewable($request, $order, $orderItem);

        $existingReview = SellerReview::query()
            ->where('order_item_id', $item->id)
            ->first();

        if ($existingReview !== null) {
            return redirect()->route('reviews.edit', $existingReview);
        }

        $item->loadMissing(['order', 'product.seller']);

        return view('seller.reviews.create', [
            'order' => $item->order,
            'orderItem' => $item,
            'seller' => $item->product?->seller,
            'review' => null,
        ]);
    }

    public function store(StoreSellerReviewRequest $request, Order $order, OrderItem $orderItem): RedirectResponse
    {
        $item = $this->authorizeReviewable($request, $order, $orderItem);
        $seller = $item->product?->seller;
        $validated = $request->safe()->only(['rating', 'body']);

        SellerReview::query()->firstOrCreate(
            ['order_item_id' => $item->id],
            [
                'buyer_id' => $request->user()->id,
                'seller_id' => $seller->id,
                'rating' => $validated['rating'],
                'body' => $validated['body'] ?? null,
            ],
        );

        return redirect()->route('sellers.show', $seller)
            ->with('status', __('Thank you for reviewing this seller.'));
    }

    public function edit(Request $request, SellerReview $review): View
    {
        $review = $this->authorizeReviewOwnership($request, $review);
        $orderItem = $review->orderItem;

        return view('seller.reviews.edit', [
            'order' => $orderItem->order,
            'orderItem' => $orderItem,
            'seller' => $orderItem->product?->seller,
            'review' => $review,
        ]);
    }

    public function update(UpdateSellerReviewRequest $request, SellerReview $review): RedirectResponse
    {
        $review = $this->authorizeReviewOwnership($request, $review);
        $review->update($request->safe()->only(['rating', 'body']));

        return redirect()->route('sellers.show', $review->seller_id)
            ->with('status', __('Review updated.'));
    }

    private function authorizeReviewable(Request $request, Order $order, OrderItem $orderItem): OrderItem
    {
        $ownedOrder = Order::query()
            ->whereKey($order->id)
            ->where('buyer_id', $request->user()->id)
            ->firstOrFail();

        abort_unless($orderItem->order_id === $ownedOrder->id, 404);

        $orderItem->setRelation('order', $ownedOrder);
        $orderItem->loadMissing('product.seller');

        $failure = $orderItem->sellerReviewEligibilityFailure($request->user(), $ownedOrder);

        abort_if($failure === OrderItem::REVIEW_FAILURE_SELLER_INELIGIBLE, 404);

        if ($failure !== null) {
            abort(409, $this->reviewFailureMessage($failure));
        }

        return $orderItem;
    }

    private function authorizeReviewOwnership(Request $request, SellerReview $review): SellerReview
    {
        abort_unless($review->isOwnedBy($request->user()), 404);

        $review->loadMissing(['orderItem.order', 'orderItem.product.seller']);
        $orderItem = $review->orderItem;
        abort_if($orderItem === null || $orderItem->order === null, 404);

        $failure = $orderItem->sellerReviewEligibilityFailure($request->user(), $orderItem->order);

        abort_if(in_array($failure, [
            OrderItem::REVIEW_FAILURE_NOT_BUYER,
            OrderItem::REVIEW_FAILURE_WRONG_ORDER,
            OrderItem::REVIEW_FAILURE_SELLER_INELIGIBLE,
        ], true), 404);

        if ($failure !== null) {
            abort(409, $this->reviewFailureMessage($failure));
        }

        return $review;
    }

    private function reviewFailureMessage(string $failure): string
    {
        return match ($failure) {
            OrderItem::REVIEW_FAILURE_ORDER_CANCELLED => __('Cancelled orders cannot be changed.'),
            OrderItem::REVIEW_FAILURE_NOT_COMPLETED => __('You can review a seller only after an order is completed.'),
            OrderItem::REVIEW_FAILURE_HANDOVER_NOT_VERIFIED => __('A verified handover is required before reviewing this seller.'),
            OrderItem::REVIEW_FAILURE_DISPUTED => __('An unresolved dispute prevents reviewing this seller.'),
            OrderItem::REVIEW_FAILURE_SELF_REVIEW => __('You cannot review your own seller profile.'),
            default => __('You can review a seller only after an order is completed.'),
        };
    }
}
