<?php

use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OfferExpiredNotification;
use Illuminate\Support\Str;

/**
 * @param  array<string, mixed>  $attributes
 */
function stalenessOfferProduct(User $seller, array $attributes = []): Product
{
    return Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->create(array_merge([
            'title' => 'Staleness Item',
            'price_minor' => 100000,
        ], $attributes));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function stalenessCheckoutPayload(array $overrides = []): array
{
    return array_merge([
        'idempotency_key' => (string) Str::uuid(),
        'fulfillment_method' => Order::FULFILLMENT_PICKUP,
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function stalenessAcceptedOffer(User $buyer, User $seller, Product $product, array $attributes = []): Offer
{
    $offer = Offer::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->accepted()
        ->create(array_merge(['amount_minor' => 75000], $attributes));

    $product->forceFill(['reservation_token' => $offer->checkout_hold_token])->save();

    return $offer;
}

test('unanswered offers expire after seven days and allow a new offer', function () {
    $this->travelTo('2026-11-30 12:00:00');

    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = stalenessOfferProduct($seller);
    $offer = Offer::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->pending()
        ->create();

    Notification::fake();

    $this->travel(8)->days();

    $this->actingAs($buyer)
        ->get(route('offers.index'))
        ->assertOk();

    expect($offer->fresh()->status)->toBe(Offer::STATUS_EXPIRED);

    Notification::assertSentTo($seller, OfferExpiredNotification::class);

    $this->actingAs($buyer)
        ->get(route('offers.create', $product))
        ->assertOk();
});

test('an expired accepted hold releases the product and makes the offer checkout stale', function () {
    $this->travelTo('2026-11-30 12:00:00');

    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = stalenessOfferProduct($seller);
    $offer = stalenessAcceptedOffer($buyer, $seller, $product);

    Notification::fake();

    $this->travel(31)->minutes();

    $this->actingAs($buyer)
        ->get(route('checkout.create', [$product, 'offer_id' => $offer->id]))
        ->assertRedirect(route('products.show', $product->slug))
        ->assertSessionHas('error', 'This offer is no longer available for checkout.');

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), stalenessCheckoutPayload(['offer_id' => $offer->id]))
        ->assertConflict();

    expect($offer->fresh()->status)->toBe(Offer::STATUS_EXPIRED)
        ->and($offer->fresh()->checkout_hold_token)->toBeNull()
        ->and($product->fresh()->reservation_token)->toBeNull()
        ->and(Order::count())->toBe(0);

    Notification::assertSentTo($buyer, OfferExpiredNotification::class);

    $this->actingAs($buyer)
        ->get(route('products.show', $product->slug))
        ->assertOk()
        ->assertViewHas('canPurchase', true)
        ->assertViewHas('canOffer', true)
        ->assertViewHas('canCheckoutOffer', false);
});

test('expiry only clears a reservation when the hold token still matches', function () {
    $this->travelTo('2026-11-30 12:00:00');

    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = stalenessOfferProduct($seller);
    $offer = Offer::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->accepted()
        ->create(['amount_minor' => 75000]);
    $product->forceFill(['reservation_token' => 'RM-OTHERHOLD'])->save();

    $this->travel(31)->minutes();

    $this->actingAs($buyer)
        ->get(route('offers.index'))
        ->assertOk();

    expect($offer->fresh()->status)->toBe(Offer::STATUS_EXPIRED)
        ->and($product->fresh()->reservation_token)->toBe('RM-OTHERHOLD');

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), stalenessCheckoutPayload(['offer_id' => $offer->id]))
        ->assertConflict();

    expect(Order::count())->toBe(0);
});

test('replay is checked before hold expiry so an existing order is not disturbed', function () {
    $this->travelTo('2026-11-30 12:00:00');

    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = stalenessOfferProduct($seller);
    $offer = stalenessAcceptedOffer($buyer, $seller, $product);
    $payload = stalenessCheckoutPayload(['offer_id' => $offer->id]);

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), $payload)
        ->assertRedirect();

    $order = Order::query()->where('buyer_id', $buyer->id)->firstOrFail();

    Notification::fake();

    $this->travel(31)->minutes();

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), $payload)
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('status', 'This order was already placed.');

    expect(Order::count())->toBe(1)
        ->and($offer->fresh()->status)->toBe(Offer::STATUS_ACCEPTED)
        ->and($offer->fresh()->accepted_order_id)->toBe($order->id)
        ->and($product->fresh()->reservation_token)->toBe($order->order_number);

    Notification::assertNotSentTo($buyer, OfferExpiredNotification::class);
});
