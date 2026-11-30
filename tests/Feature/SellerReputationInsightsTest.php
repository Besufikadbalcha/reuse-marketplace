<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SellerReview;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @param  array<string, mixed>  $productAttributes
 * @param  array<string, mixed>  $orderAttributes
 * @param  array<string, mixed>  $itemAttributes
 * @return array{0: SellerReview, 1: OrderItem, 2: Order, 3: Product}
 */
function sellerReputationInsightsTestVerifiedReview(
    User $seller,
    User $buyer,
    int $rating = 5,
    ?Carbon $createdAt = null,
    array $productAttributes = [],
    array $orderAttributes = [],
    array $itemAttributes = [],
): array {
    $product = Product::factory()->for($seller, 'seller')->approved()->create(array_merge([
        'title' => 'Reputation Product '.fake()->unique()->numerify('####'),
    ], $productAttributes));

    $order = Order::factory()->for($buyer, 'buyer')->completed()->create(array_merge([
        'order_number' => 'RM-REP-'.fake()->unique()->numerify('########'),
    ], $orderAttributes));

    $item = OrderItem::factory()
        ->for($order)
        ->for($product, 'product')
        ->completedForSeller()
        ->create($itemAttributes);

    $review = SellerReview::factory()->create([
        'seller_id' => $seller->id,
        'buyer_id' => $buyer->id,
        'order_item_id' => $item->id,
        'rating' => $rating,
        'body' => 'Public feedback '.fake()->unique()->numerify('####'),
    ]);

    if ($createdAt !== null) {
        SellerReview::query()->whereKey($review->id)->update(['created_at' => $createdAt]);
    }

    return [$review, $item, $order, $product];
}

function sellerReputationInsightsTestUpdateItem(OrderItem $item, array $attributes): void
{
    OrderItem::query()->whereKey($item->id)->update($attributes);
}

test('guests cannot view seller reputation insights', function () {
    $this->get(route('seller.reputation.index'))
        ->assertRedirect(route('login'));
});

test('an authenticated account without seller activity sees a useful empty state', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('seller.reputation.index'))
        ->assertOk()
        ->assertSee('No verified seller activity yet')
        ->assertSee('These figures use only verified-transaction reviews')
        ->assertSee('No verified-transaction reviews yet.');

    expect($response->viewData('summary'))->toMatchArray([
        'average' => 0.0,
        'reviewCount' => 0,
        'verifiedCount' => 0,
        'hasActivity' => false,
    ])
        ->and($response->viewData('summary')['breakdown'])->toBe([1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0])
        ->and($response->viewData('recentFeedback')->all())->toBe([]);
});

test('it calculates the verified average rating and exact one to five star breakdown', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $otherSeller = User::factory()->create();
    $otherBuyer = User::factory()->create();

    foreach ([5, 4, 3, 2, 1] as $rating) {
        sellerReputationInsightsTestVerifiedReview($seller, $buyer, $rating);
    }

    sellerReputationInsightsTestVerifiedReview($otherSeller, $otherBuyer, 5);

    $response = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk();

    expect($response->viewData('summary'))->toMatchArray([
        'average' => 3.0,
        'reviewCount' => 5,
        'verifiedCount' => 5,
        'hasActivity' => true,
        'breakdown' => [1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1],
    ]);
});

test('reviews from unverified transactions are excluded from reputation metrics', function (string $scenario) {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    [, $item, $order] = sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5);

    match ($scenario) {
        'cancelled order' => Order::query()->whereKey($order->id)->update(['status' => Order::STATUS_CANCELLED]),
        'pending fulfillment' => sellerReputationInsightsTestUpdateItem($item, [
            'fulfillment_status' => OrderItem::FULFILLMENT_PENDING,
            'seller_cash_received_at' => null,
            'buyer_confirmed_received_at' => null,
        ]),
        'missing cash receipt' => sellerReputationInsightsTestUpdateItem($item, ['seller_cash_received_at' => null]),
        'missing buyer confirmation' => sellerReputationInsightsTestUpdateItem($item, ['buyer_confirmed_received_at' => null]),
        'unresolved dispute' => sellerReputationInsightsTestUpdateItem($item, [
            'buyer_disputed_at' => '2026-11-27 12:00:00',
            'dispute_resolved_at' => null,
        ]),
    };

    $response = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk();

    expect($response->viewData('summary'))->toMatchArray([
        'average' => 0.0,
        'reviewCount' => 0,
        'verifiedCount' => 0,
    ])
        ->and($response->viewData('summary')['breakdown'])->toBe([1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0])
        ->and($response->viewData('recentFeedback')->all())->toBe([]);
})->with([
    'cancelled order' => ['cancelled order'],
    'pending fulfillment' => ['pending fulfillment'],
    'missing cash receipt' => ['missing cash receipt'],
    'missing buyer confirmation' => ['missing buyer confirmation'],
    'unresolved dispute' => ['unresolved dispute'],
]);

test('self purchased and admin seller activity is excluded', function (string $state) {
    $buyer = User::factory()->create();
    $seller = match ($state) {
        'self purchase' => $buyer,
        'admin seller' => User::factory()->admin()->create(),
    };

    sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5);

    $response = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk();

    expect($response->viewData('summary'))->toMatchArray([
        'average' => 0.0,
        'reviewCount' => 0,
        'verifiedCount' => 0,
    ]);
})->with([
    'self purchase' => ['self purchase'],
    'admin seller' => ['admin seller'],
]);

test('archived seller activity is excluded from verified reputation queries', function () {
    $seller = User::factory()->archived()->create();
    $buyer = User::factory()->create();

    sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5);

    expect(SellerReview::query()->verifiedForSeller($seller)->count())->toBe(0)
        ->and($seller->verifiedCompletedTradesCount())->toBe(0);
});

test('reviews with inconsistent seller ownership are excluded for both accounts', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();
    $buyer = User::factory()->create();
    [$review] = sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5);

    SellerReview::query()->whereKey($review->id)->update(['seller_id' => $otherSeller->id]);

    $sellerResponse = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk();

    expect($sellerResponse->viewData('summary'))->toMatchArray([
        'reviewCount' => 0,
        'verifiedCount' => 1,
    ]);

    $otherResponse = $this->actingAs($otherSeller)
        ->get(route('seller.reputation.index'))
        ->assertOk();

    expect($otherResponse->viewData('summary'))->toMatchArray([
        'reviewCount' => 0,
        'verifiedCount' => 0,
    ]);
});

test('a resolved dispute still counts as a verified transaction and review', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    [, $item] = sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5);

    sellerReputationInsightsTestUpdateItem($item, [
        'buyer_disputed_at' => '2026-11-27 12:00:00',
        'dispute_resolved_at' => '2026-11-27 13:00:00',
    ]);

    $response = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk();

    expect($response->viewData('summary'))->toMatchArray([
        'average' => 5.0,
        'reviewCount' => 1,
        'verifiedCount' => 1,
    ]);
});

test('monthly trends include zero month buckets and use review timestamps', function () {
    $this->travelTo(Carbon::parse('2026-11-27 12:00:00'));

    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5, Carbon::parse('2026-06-10 10:00:00'));
    sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5, Carbon::parse('2026-10-03 10:00:00'));
    sellerReputationInsightsTestVerifiedReview($seller, $buyer, 4, Carbon::parse('2026-10-20 10:00:00'));
    sellerReputationInsightsTestVerifiedReview($seller, $buyer, 2, Carbon::parse('2026-11-05 10:00:00'));
    sellerReputationInsightsTestVerifiedReview($seller, $buyer, 1, Carbon::parse('2026-01-10 10:00:00'));

    $response = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk();

    $trend = $response->viewData('trend');

    expect($trend->pluck('key')->all())->toBe(['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'])
        ->and($trend->pluck('reviews', 'key')->all())->toBe([
            '2026-06' => 1,
            '2026-07' => 0,
            '2026-08' => 0,
            '2026-09' => 0,
            '2026-10' => 2,
            '2026-11' => 1,
        ])
        ->and($trend->keyBy('key')->get('2026-10')['average'])->toBe(4.5)
        ->and($trend->keyBy('key')->get('2026-07')['average'])->toBeNull();
});

test('verified transaction count matches the stage two badge calculation', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    foreach (range(1, 3) as $index) {
        sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5);
    }

    [, $invalidItem] = sellerReputationInsightsTestVerifiedReview($seller, $buyer, 1);
    sellerReputationInsightsTestUpdateItem($invalidItem, ['buyer_confirmed_received_at' => null]);

    $response = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk();

    expect($response->viewData('summary')['verifiedCount'])->toBe($seller->verifiedCompletedTradesCount())
        ->and($response->viewData('summary')['verifiedCount'])->toBe(3)
        ->and($response->viewData('summary')['reviewCount'])->toBe(3);
});

test('recent feedback exposes only public fields and is limited to five verified reviews', function () {
    $this->travelTo(Carbon::parse('2026-11-27 12:00:00'));

    $seller = User::factory()->create();
    $privateEmail = 'private-buyer-1@example.test';
    $privateOrderNumber = 'SECRET-ORDER-1';
    $privateProductTitle = 'SECRET PRODUCT TITLE';
    $privatePrice = Product::formatMoney(987654);

    foreach (range(1, 6) as $index) {
        $buyer = User::factory()->create([
            'name' => "Public Buyer {$index}",
            'email' => "private-buyer-{$index}@example.test",
        ]);

        sellerReputationInsightsTestVerifiedReview(
            $seller,
            $buyer,
            4,
            Carbon::parse('2026-11-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT).' 10:00:00'),
            ['title' => $privateProductTitle],
            ['order_number' => $index === 1 ? $privateOrderNumber : 'RM-REP-'.fake()->unique()->numerify('########')],
            ['price_minor' => 987654],
        );
    }

    $response = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk()
        ->assertSee('Public Buyer 6')
        ->assertDontSee('Public Buyer 1')
        ->assertDontSee($privateEmail)
        ->assertDontSee($privateOrderNumber)
        ->assertDontSee($privateProductTitle)
        ->assertDontSee($privatePrice);

    expect($response->viewData('recentFeedback'))->toHaveCount(5)
        ->and($response->viewData('recentFeedback')->pluck('buyerName')->all())->toBe([
            'Public Buyer 6',
            'Public Buyer 5',
            'Public Buyer 4',
            'Public Buyer 3',
            'Public Buyer 2',
        ]);

    foreach ($response->viewData('recentFeedback') as $feedback) {
        expect(array_keys($feedback))->toBe(['rating', 'body', 'buyerName', 'date']);
    }
});

test('improvement insights and badge progress are derived from verified aggregates', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    sellerReputationInsightsTestVerifiedReview($seller, $buyer, 1);
    sellerReputationInsightsTestVerifiedReview($seller, $buyer, 2);

    $response = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk()
        ->assertSee('Badge progress')
        ->assertSee('Improvement insights')
        ->assertSee('Trusted Seller');

    $insights = $response->viewData('insights');

    expect($insights)->toContain('2 of 2 verified-transaction reviews are 1 or 2 stars. Check listing accuracy and handover quality.')
        ->and($insights)->toContain('Your verified-transaction average is 1.5 out of 5. Reach 4.5 to work toward the Trusted Seller badge.');

    $progress = $response->viewData('badgeProgress');

    expect($progress[User::BADGE_VERIFIED]['earned'])->toBeTrue()
        ->and($progress[User::BADGE_TRUSTED]['earned'])->toBeFalse()
        ->and($progress[User::BADGE_TRUSTED]['remaining']['transactions'])->toBe(8)
        ->and($progress[User::BADGE_TRUSTED]['remaining']['reviews'])->toBe(3)
        ->and($progress[User::BADGE_TRUSTED]['met']['rating'])->toBeFalse()
        ->and($progress[User::BADGE_TOP_RATED]['earned'])->toBeFalse();
});

test('all three badges show as earned when verified thresholds are met', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    foreach (range(1, 20) as $index) {
        sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5);
    }

    $response = $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk()
        ->assertSee('Earned');

    $progress = $response->viewData('badgeProgress');

    expect($progress[User::BADGE_VERIFIED]['earned'])->toBeTrue()
        ->and($progress[User::BADGE_TRUSTED]['earned'])->toBeTrue()
        ->and($progress[User::BADGE_TOP_RATED]['earned'])->toBeTrue();
});

test('reputation dashboard strings are translated in amharic and afaan oromoo', function (string $locale, string $title) {
    $this->withSession(['locale' => $locale])
        ->actingAs(User::factory()->create())
        ->get(route('seller.reputation.index'))
        ->assertOk()
        ->assertSee($title);
})->with([
    'Amharic' => ['am', 'የሻጭ ስም ዝና ግንዛቤዎች'],
    'Afaan Oromoo' => ['om', "Waa'ee maqaa shijoo cimaa"],
]);

test('the reputation dashboard uses a fixed number of aggregate queries', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    foreach (range(1, 3) as $index) {
        sellerReputationInsightsTestVerifiedReview($seller, $buyer, 5);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    $this->actingAs($seller)
        ->get(route('seller.reputation.index'))
        ->assertOk();

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $reputationQueries = collect($queries)->filter(fn (array $query): bool => str_contains($query['query'], 'seller_reviews')
        || str_contains($query['query'], 'order_items')
        || str_contains($query['query'], 'buyer_name'));

    expect($reputationQueries->count())->toBeGreaterThan(0)
        ->and($reputationQueries->count())->toBeLessThanOrEqual(4);
});
