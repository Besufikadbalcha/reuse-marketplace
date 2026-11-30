<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SellerReview;
use App\Models\User;

/**
 * @return array{0: Order, 1: OrderItem}
 */
function sellerReviewTestCompletedItem(User $buyer, User $seller, string $orderNumber): array
{
    $product = Product::factory()->for($seller, 'seller')->approved()->create();
    $order = Order::factory()->for($buyer, 'buyer')->completed()->create(['order_number' => $orderNumber]);
    $item = OrderItem::factory()
        ->for($order)
        ->for($product, 'product')
        ->completedForSeller($seller)
        ->create();

    return [$order, $item];
}

test('guests are redirected to login from review forms and actions', function (string $method, string $routeName) {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVGUEST01');
    $review = SellerReview::factory()->create([
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'order_item_id' => $item->id,
    ]);

    $url = match ($routeName) {
        'reviews.create' => route($routeName, [$order, $item]),
        'reviews.store' => route($routeName, [$order, $item]),
        default => route($routeName, $review),
    };

    $this->{$method}($url)->assertRedirect(route('login'));
})->with([
    'create form' => ['get', 'reviews.create'],
    'store action' => ['post', 'reviews.store'],
    'edit form' => ['get', 'reviews.edit'],
    'update action' => ['put', 'reviews.update'],
]);

test('a buyer can review a seller after an order item is completed', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create(['name' => 'Reviewed Seller']);
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVDONE01');

    $this->actingAs($buyer)
        ->get(route('reviews.create', [$order, $item]))
        ->assertOk()
        ->assertViewIs('seller.reviews.create')
        ->assertViewHas('orderItem')
        ->assertViewHas('seller')
        ->assertSee($seller->name);

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), [
            'rating' => 5,
            'body' => 'Great communication and a smooth handover.',
        ])
        ->assertRedirect(route('sellers.show', $seller))
        ->assertSessionHas('status', 'Thank you for reviewing this seller.');

    $this->assertDatabaseHas('seller_reviews', [
        'seller_id' => $seller->id,
        'buyer_id' => $buyer->id,
        'order_item_id' => $item->id,
        'rating' => 5,
        'body' => 'Great communication and a smooth handover.',
    ]);
});

test('a seller cannot be reviewed before the order item is completed', function (string $fulfillmentStatus) {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVPEND01');
    OrderItem::query()->whereKey($item->id)->update(['fulfillment_status' => $fulfillmentStatus]);

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => 4, 'body' => 'Too early.'])
        ->assertStatus(409);

    $this->assertDatabaseCount('seller_reviews', 0);
})->with([
    'pending' => [OrderItem::FULFILLMENT_PENDING],
    'confirmed' => [OrderItem::FULFILLMENT_CONFIRMED],
    'awaiting buyer confirmation' => [OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION],
]);

test('a completed item without a recorded cash receipt cannot be reviewed', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVNOCASH01');
    OrderItem::query()->whereKey($item->id)->update(['seller_cash_received_at' => null]);

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => 5, 'body' => 'No cash record.'])
        ->assertStatus(409);

    $this->assertDatabaseCount('seller_reviews', 0);
});

test('a completed item without buyer confirmation cannot be reviewed', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVNOCONF01');
    OrderItem::query()->whereKey($item->id)->update(['buyer_confirmed_received_at' => null]);

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => 5, 'body' => 'No buyer confirmation.'])
        ->assertStatus(409);

    $this->assertDatabaseCount('seller_reviews', 0);
});

test('an unresolved buyer dispute prevents reviewing a seller', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVDISP01');
    OrderItem::query()->whereKey($item->id)->update([
        'buyer_disputed_at' => now(),
        'buyer_dispute_reason' => 'Item not received.',
        'dispute_resolved_at' => null,
    ]);

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => 5, 'body' => 'Disputed.'])
        ->assertStatus(409);

    $this->assertDatabaseCount('seller_reviews', 0);
});

test('a cancelled order cannot be reviewed', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVCANCEL01');
    Order::query()->whereKey($order->id)->update(['status' => Order::STATUS_CANCELLED]);

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => 5, 'body' => 'Cancelled.'])
        ->assertStatus(409);

    $this->assertDatabaseCount('seller_reviews', 0);
});

test('admin and archived sellers cannot be reviewed', function () {
    $buyer = User::factory()->create();
    $sellers = [
        User::factory()->admin()->create(),
        User::factory()->archived()->create(),
    ];

    foreach ($sellers as $index => $seller) {
        [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, sprintf('RM-REVBADSELLER%02d', $index));

        $this->actingAs($buyer)
            ->post(route('reviews.store', [$order, $item]), ['rating' => 5, 'body' => 'Ineligible seller.'])
            ->assertNotFound();
    }

    $this->assertDatabaseCount('seller_reviews', 0);
});

test('a user cannot review an order they do not own', function () {
    $buyer = User::factory()->create();
    $otherBuyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVOTHER01');

    $this->actingAs($otherBuyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => 5, 'body' => 'Not my order.'])
        ->assertNotFound();

    $this->assertDatabaseCount('seller_reviews', 0);
});

test('a buyer cannot review their own seller profile', function () {
    $buyer = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $buyer, 'RM-REVOWN01');

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => 5, 'body' => 'Self review.'])
        ->assertStatus(409);

    $this->assertDatabaseCount('seller_reviews', 0);
});

test('only one review is stored for an order item', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVDUPE01');

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => 4, 'body' => 'First review.'])
        ->assertRedirect(route('sellers.show', $seller));

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => 1, 'body' => 'Second review.'])
        ->assertRedirect(route('sellers.show', $seller));

    $this->assertDatabaseCount('seller_reviews', 1)
        ->assertDatabaseHas('seller_reviews', [
            'order_item_id' => $item->id,
            'rating' => 4,
            'body' => 'First review.',
        ]);
});

test('review ratings outside one to five are rejected', function (mixed $rating, string $message) {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVRATE01');

    $this->actingAs($buyer)
        ->post(route('reviews.store', [$order, $item]), ['rating' => $rating, 'body' => 'Invalid rating.'])
        ->assertSessionHasErrors('rating', $message);

    $this->assertDatabaseCount('seller_reviews', 0);
})->with([
    'zero' => [0, 'Choose a rating between 1 and 5.'],
    'six' => [6, 'Choose a rating between 1 and 5.'],
    'not a number' => ['high', 'Choose a valid rating.'],
]);

test('the review author can edit their review but other users cannot', function () {
    $buyer = User::factory()->create();
    $otherBuyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVEDIT01');
    $review = SellerReview::factory()->create([
        'seller_id' => $seller->id,
        'buyer_id' => $buyer->id,
        'order_item_id' => $item->id,
        'rating' => 5,
        'body' => 'Original review.',
    ]);

    $this->actingAs($buyer)
        ->get(route('reviews.edit', $review))
        ->assertOk()
        ->assertViewIs('seller.reviews.edit')
        ->assertSee('Original review.');

    $this->actingAs($buyer)
        ->put(route('reviews.update', $review), ['rating' => 2, 'body' => 'Updated review.'])
        ->assertRedirect(route('sellers.show', $seller))
        ->assertSessionHas('status', 'Review updated.');

    $this->assertDatabaseHas('seller_reviews', [
        'id' => $review->id,
        'rating' => 2,
        'body' => 'Updated review.',
    ]);

    $this->actingAs($otherBuyer)
        ->get(route('reviews.edit', $review))
        ->assertNotFound();

    $this->actingAs($otherBuyer)
        ->put(route('reviews.update', $review), ['rating' => 5, 'body' => 'Hijacked review.'])
        ->assertNotFound();

    expect($review->fresh()->body)->toBe('Updated review.');
});

test('a completed review redirects its create route to the edit form', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVREDIR01');
    $review = SellerReview::factory()->create([
        'seller_id' => $seller->id,
        'buyer_id' => $buyer->id,
        'order_item_id' => $item->id,
    ]);

    $this->actingAs($buyer)
        ->get(route('reviews.create', [$order, $item]))
        ->assertRedirect(route('reviews.edit', $review));
});

test('seller rating and review count include only that sellers reviews', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    foreach ([['RM-REVAVG01', 4], ['RM-REVAVG02', 5]] as [$orderNumber, $rating]) {
        $buyer = User::factory()->create();
        [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, $orderNumber);

        SellerReview::factory()->create([
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'order_item_id' => $item->id,
            'rating' => $rating,
        ]);
    }

    [$otherOrder, $otherItem] = sellerReviewTestCompletedItem(User::factory()->create(), $otherSeller, 'RM-REVAVG03');
    SellerReview::factory()->create([
        'seller_id' => $otherSeller->id,
        'buyer_id' => $otherOrder->buyer_id,
        'order_item_id' => $otherItem->id,
        'rating' => 1,
    ]);

    expect($seller->averageSellerRating())->toBe(4.5)
        ->and($seller->sellerReviewsCount())->toBe(2)
        ->and($otherSeller->sellerReviewsCount())->toBe(1);
});

test('the seller profile displays the average rating and review count', function () {
    $seller = User::factory()->create(['name' => 'Rated Seller']);

    foreach ([['RM-REVPROF01', 4], ['RM-REVPROF02', 5]] as [$orderNumber, $rating]) {
        $buyer = User::factory()->create();
        [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, $orderNumber);

        SellerReview::factory()->create([
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'order_item_id' => $item->id,
            'rating' => $rating,
            'body' => 'Helpful seller.',
        ]);
    }

    $this->get(route('sellers.show', $seller))
        ->assertOk()
        ->assertSee('Ratings & reviews')
        ->assertSee('4.5')
        ->assertSee('2');
});

test('the order detail exposes review links for reviewable and already reviewed items', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $reviewableItem] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVLINK01');

    $review = SellerReview::factory()->create([
        'seller_id' => $seller->id,
        'buyer_id' => $buyer->id,
        'order_item_id' => $reviewableItem->id,
    ]);

    $otherSeller = User::factory()->create();
    [$secondOrder, $secondItem] = sellerReviewTestCompletedItem($buyer, $otherSeller, 'RM-REVLINK02');
    OrderItem::query()->whereKey($secondItem->id)->update(['fulfillment_status' => OrderItem::FULFILLMENT_CONFIRMED]);

    $response = $this->actingAs($buyer)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertViewHas('reviewableItemIds')
        ->assertViewHas('reviewIdsByItem')
        ->assertSee(route('reviews.edit', $review), false);

    expect($response->viewData('reviewableItemIds'))->toContain($reviewableItem->id)
        ->and($response->viewData('reviewIdsByItem'))->toBe([$reviewableItem->id => $review->id]);

    $secondResponse = $this->actingAs($buyer)
        ->get(route('orders.show', $secondOrder))
        ->assertOk();

    expect($secondResponse->viewData('reviewableItemIds'))->not->toContain($secondItem->id);
});

test('order page review links match server-side review eligibility', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $verifiedItem] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVELIG01');

    $noCashItem = OrderItem::factory()->for($order)->for(Product::factory()->for($seller, 'seller'), 'product')->completedForSeller()->create();
    $noConfirmationItem = OrderItem::factory()->for($order)->for(Product::factory()->for($seller, 'seller'), 'product')->completedForSeller()->create();
    $disputedItem = OrderItem::factory()->for($order)->for(Product::factory()->for($seller, 'seller'), 'product')->completedForSeller()->create();
    $adminItem = OrderItem::factory()->for($order)->for(Product::factory()->for(User::factory()->admin(), 'seller'), 'product')->completedForSeller()->create();
    $archivedItem = OrderItem::factory()->for($order)->for(Product::factory()->for(User::factory()->archived(), 'seller'), 'product')->completedForSeller()->create();
    $selfItem = OrderItem::factory()->for($order)->for(Product::factory()->for($buyer, 'seller'), 'product')->completedForSeller()->create();

    OrderItem::query()->whereKey($noCashItem->id)->update(['seller_cash_received_at' => null]);
    OrderItem::query()->whereKey($noConfirmationItem->id)->update(['buyer_confirmed_received_at' => null]);
    OrderItem::query()->whereKey($disputedItem->id)->update(['buyer_disputed_at' => now(), 'dispute_resolved_at' => null]);

    $response = $this->actingAs($buyer)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee(route('reviews.create', [$order, $verifiedItem]), false);

    expect($response->viewData('reviewableItemIds'))->toBe([$verifiedItem->id]);

    foreach ([$noCashItem, $noConfirmationItem, $disputedItem, $adminItem, $archivedItem, $selfItem] as $item) {
        $response->assertDontSee(route('reviews.create', [$order, $item]), false);
    }

    [$cancelledOrder, $cancelledItem] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVELIG02');
    Order::query()->whereKey($cancelledOrder->id)->update(['status' => Order::STATUS_CANCELLED]);

    $cancelledResponse = $this->actingAs($buyer)
        ->get(route('orders.show', $cancelledOrder))
        ->assertOk();

    expect($cancelledResponse->viewData('reviewableItemIds'))->not->toContain($cancelledItem->id);
});

test('the seller profile displays individual reviews without private buyer details', function () {
    $seller = User::factory()->create(['name' => 'Public Seller']);
    $buyer = User::factory()->create([
        'name' => 'Public Reviewer',
        'email' => 'private-reviewer@example.test',
    ]);
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVPRIV01');
    Order::query()->whereKey($order->id)->update([
        'order_number' => 'RM-REVPRIV01',
        'contact_phone' => '+15551239999',
    ]);

    $review = SellerReview::factory()->create([
        'seller_id' => $seller->id,
        'buyer_id' => $buyer->id,
        'order_item_id' => $item->id,
        'rating' => 4,
        'body' => 'Great handover.',
    ]);

    $this->get(route('sellers.show', $seller))
        ->assertOk()
        ->assertSee('Buyer reviews')
        ->assertSee('Public Reviewer')
        ->assertSee('Great handover.')
        ->assertSee('4 / 5')
        ->assertSee($review->created_at?->format('M j, Y'), false)
        ->assertDontSee('private-reviewer@example.test')
        ->assertDontSee('+15551239999')
        ->assertDontSee('RM-REVPRIV01');
});

test('an author cannot edit a review after the transaction becomes ineligible', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    [$order, $item] = sellerReviewTestCompletedItem($buyer, $seller, 'RM-REVEDITINEL01');
    $review = SellerReview::factory()->create([
        'seller_id' => $seller->id,
        'buyer_id' => $buyer->id,
        'order_item_id' => $item->id,
        'rating' => 5,
        'body' => 'Original review.',
    ]);

    OrderItem::query()->whereKey($item->id)->update([
        'buyer_disputed_at' => now(),
        'dispute_resolved_at' => null,
    ]);

    $this->actingAs($buyer)
        ->get(route('reviews.edit', $review))
        ->assertStatus(409);

    $this->actingAs($buyer)
        ->put(route('reviews.update', $review), ['rating' => 1, 'body' => 'Changed review.'])
        ->assertStatus(409);

    expect($review->fresh()->rating)->toBe(5)
        ->and($review->fresh()->body)->toBe('Original review.');
});
