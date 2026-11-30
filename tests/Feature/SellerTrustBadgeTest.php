<?php

use App\Models\Favorite;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SellerReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * @param  array<int, int>  $ratings
 * @return array{0: Order, 1: array<int, OrderItem>}
 */
function sellerTrustBadgeTestVerifiedItems(User $seller, User $buyer, int $count, array $ratings = []): array
{
    $order = Order::factory()->for($buyer, 'buyer')->completed()->create();
    $items = [];

    for ($index = 0; $index < $count; $index++) {
        $product = Product::factory()->for($seller, 'seller')->approved()->create();
        $item = OrderItem::factory()
            ->for($order)
            ->for($product, 'product')
            ->completedForSeller()
            ->create();

        if (array_key_exists($index, $ratings)) {
            SellerReview::factory()->create([
                'seller_id' => $seller->id,
                'buyer_id' => $buyer->id,
                'order_item_id' => $item->id,
                'rating' => $ratings[$index],
            ]);
        }

        $items[] = $item;
    }

    return [$order, $items];
}

function sellerTrustBadgeTestReview(User $seller, User $buyer, OrderItem $item, int $rating): SellerReview
{
    return SellerReview::factory()->create([
        'seller_id' => $seller->id,
        'buyer_id' => $buyer->id,
        'order_item_id' => $item->id,
        'rating' => $rating,
    ]);
}

function sellerTrustBadgeTestPublicProduct(User $seller): Product
{
    return Product::factory()->for($seller, 'seller')->approved()->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function sellerTrustBadgeTestUpdateItem(OrderItem $item, array $attributes): void
{
    OrderItem::query()->whereKey($item->id)->update($attributes);
}

test('verified seller badge requires at least one verified completed transaction', function (int $count, array $expected) {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    sellerTrustBadgeTestVerifiedItems($seller, $buyer, $count);

    expect($seller->verifiedCompletedTradesCount())->toBe($count)
        ->and($seller->trustBadges())->toBe($expected);
})->with([
    'no transactions' => [0, []],
    'one transaction' => [1, [User::BADGE_VERIFIED]],
]);

test('trusted seller badge requires ten verified transactions five reviews and a 4.5 average', function (int $count, array $ratings, array $expected) {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    sellerTrustBadgeTestVerifiedItems($seller, $buyer, $count, $ratings);

    expect($seller->trustBadges())->toBe($expected);
})->with([
    'minimum qualifying values' => [10, [4, 4, 5, 5, 5], [User::BADGE_VERIFIED, User::BADGE_TRUSTED]],
    'nine transactions' => [9, array_fill(0, 5, 5), [User::BADGE_VERIFIED]],
    'four reviews' => [10, array_fill(0, 4, 5), [User::BADGE_VERIFIED]],
    '4.4 average rating' => [10, [4, 4, 4, 5, 5], [User::BADGE_VERIFIED]],
]);

test('top rated seller badge requires twenty reviews and a 4.8 average', function (int $count, array $ratings, array $expected) {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    sellerTrustBadgeTestVerifiedItems($seller, $buyer, $count, $ratings);

    expect($seller->trustBadges())->toBe($expected);
})->with([
    'minimum qualifying values' => [
        20,
        array_merge(array_fill(0, 16, 5), array_fill(16, 4, 4)),
        [User::BADGE_VERIFIED, User::BADGE_TRUSTED, User::BADGE_TOP_RATED],
    ],
    'nineteen reviews' => [19, array_fill(0, 19, 5), [User::BADGE_VERIFIED, User::BADGE_TRUSTED]],
    '4.75 average rating' => [
        20,
        array_merge(array_fill(0, 15, 5), array_fill(15, 5, 4)),
        [User::BADGE_VERIFIED, User::BADGE_TRUSTED],
    ],
]);

test('unverified order items do not earn seller trust badges', function (array $attributes) {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    [, $items] = sellerTrustBadgeTestVerifiedItems($seller, $buyer, 1, [5]);

    sellerTrustBadgeTestUpdateItem($items[0], $attributes);

    expect($seller->trustBadges())->toBe([]);
})->with([
    'pending fulfillment' => [[
        'fulfillment_status' => OrderItem::FULFILLMENT_PENDING,
        'seller_cash_received_at' => null,
        'buyer_confirmed_received_at' => null,
    ]],
    'missing cash receipt' => [['seller_cash_received_at' => null]],
    'missing buyer confirmation' => [['buyer_confirmed_received_at' => null]],
    'unresolved dispute' => [[
        'buyer_disputed_at' => '2026-11-27 12:00:00',
        'dispute_resolved_at' => null,
    ]],
]);

test('a cancelled order does not earn a verified seller badge', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    [$order] = sellerTrustBadgeTestVerifiedItems($seller, $buyer, 1);

    Order::query()->whereKey($order->id)->update(['status' => Order::STATUS_CANCELLED]);

    expect($seller->trustBadges())->toBe([]);
});

test('a resolved dispute still counts as a verified transaction', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    [, $items] = sellerTrustBadgeTestVerifiedItems($seller, $buyer, 1);

    sellerTrustBadgeTestUpdateItem($items[0], [
        'buyer_disputed_at' => '2026-11-27 12:00:00',
        'dispute_resolved_at' => '2026-11-27 13:00:00',
    ]);

    expect($seller->trustBadges())->toBe([User::BADGE_VERIFIED]);
});

test('self purchased items do not earn seller trust badges', function () {
    $buyer = User::factory()->create();

    sellerTrustBadgeTestVerifiedItems($buyer, $buyer, 1);

    expect($buyer->trustBadges())->toBe([]);
});

test('admin and archived sellers do not earn seller trust badges', function (string $state) {
    $seller = $state === 'admin' ? User::factory()->admin()->create() : User::factory()->archived()->create();
    $buyer = User::factory()->create();

    sellerTrustBadgeTestVerifiedItems($seller, $buyer, 1);

    expect($seller->trustBadges())->toBe([]);
})->with([
    'admin' => ['admin'],
    'archived' => ['archived'],
]);

test('reviews with inconsistent seller ownership do not count toward badges', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();
    $buyer = User::factory()->create();
    [, $items] = sellerTrustBadgeTestVerifiedItems($seller, $buyer, 10);

    foreach (array_slice($items, 0, 5) as $item) {
        sellerTrustBadgeTestReview($otherSeller, $buyer, $item, 5);
    }

    $badges = User::trustBadgesForSellers(collect([$seller, $otherSeller]));

    expect($badges[$seller->id])->toBe([User::BADGE_VERIFIED])
        ->and($badges[$otherSeller->id])->toBe([]);
});

test('review edits and deletions recalculate trusted seller eligibility', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    sellerTrustBadgeTestVerifiedItems($seller, $buyer, 10, array_fill(0, 5, 1));

    expect($seller->trustBadges())->toBe([User::BADGE_VERIFIED]);

    SellerReview::query()->where('seller_id', $seller->id)->update(['rating' => 5]);

    expect($seller->trustBadges())->toBe([User::BADGE_VERIFIED, User::BADGE_TRUSTED]);

    SellerReview::query()->where('seller_id', $seller->id)->orderBy('id')->firstOrFail()->delete();

    expect($seller->trustBadges())->toBe([User::BADGE_VERIFIED]);
});

test('guests see earned badges on seller profiles product details and product cards', function () {
    $seller = User::factory()->create(['name' => 'Badged Seller']);
    $buyer = User::factory()->create();
    sellerTrustBadgeTestVerifiedItems($seller, $buyer, 10, [4, 4, 5, 5, 5]);
    $product = sellerTrustBadgeTestPublicProduct($seller);

    $this->get(route('sellers.show', $seller))
        ->assertOk()
        ->assertSee('Badged Seller')
        ->assertSee('Verified Seller')
        ->assertSee('Trusted Seller')
        ->assertDontSee('Top Rated Seller');

    $this->get(route('products.show', $product->slug))
        ->assertOk()
        ->assertSee('Badged Seller')
        ->assertSee('Verified Seller')
        ->assertSee('Trusted Seller')
        ->assertDontSee('Top Rated Seller');

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Verified Seller')
        ->assertSee('Trusted Seller')
        ->assertDontSee('Top Rated Seller');
});

test('favorite product cards display seller trust badges', function () {
    $user = User::factory()->create();
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    sellerTrustBadgeTestVerifiedItems($seller, $buyer, 1, [5]);
    $product = sellerTrustBadgeTestPublicProduct($seller);

    Favorite::query()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
    ]);

    $this->actingAs($user)
        ->get(route('favorites.index'))
        ->assertOk()
        ->assertSee('Verified Seller');
});

test('product card badges use a fixed number of aggregate queries', function () {
    $buyer = User::factory()->create();

    foreach (range(1, 3) as $index) {
        $seller = User::factory()->create();
        sellerTrustBadgeTestVerifiedItems($seller, $buyer, 1);
        sellerTrustBadgeTestPublicProduct($seller);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    $this->get(route('home'))->assertOk();

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $badgeQueries = collect($queries)->filter(fn (array $query): bool => str_contains($query['query'], 'verified_count')
        || str_contains($query['query'], 'review_count'));

    expect($badgeQueries->count())->toBeGreaterThan(0)
        ->and($badgeQueries->count())->toBeLessThanOrEqual(2);
});
