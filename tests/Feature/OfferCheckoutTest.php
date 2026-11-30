<?php

use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Notifications\OrderPlacedNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * @param  array<string, mixed>  $attributes
 */
function checkoutOfferProduct(User $seller, array $attributes = []): Product
{
    return Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->create(array_merge([
            'title' => 'Checkout Offer Item',
            'price_minor' => 100000,
        ], $attributes));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function checkoutOfferPayload(array $overrides = []): array
{
    return array_merge([
        'idempotency_key' => (string) Str::uuid(),
        'fulfillment_method' => Order::FULFILLMENT_PICKUP,
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function checkoutAcceptedOffer(User $buyer, User $seller, Product $product, array $attributes = []): Offer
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

test('the checkout page shows the agreed offer price and carries the offer id', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = checkoutOfferProduct($seller);
    $offer = checkoutAcceptedOffer($buyer, $seller, $product);

    $this->actingAs($buyer)
        ->get(route('checkout.create', [$product, 'offer_id' => $offer->id]))
        ->assertOk()
        ->assertViewIs('checkout.create')
        ->assertViewHas('offer', fn (Offer $viewOffer): bool => $viewOffer->id === $offer->id)
        ->assertSee('Agreed offer price')
        ->assertSee('Agreed price')
        ->assertSee('ETB 750.00')
        ->assertSee('Listed price')
        ->assertSee('ETB 1,000.00')
        ->assertSee('name="offer_id" value="'.$offer->id.'"', false);
});

test('a buyer can complete checkout at the agreed offer price', function () {
    $seller = User::factory()->create(['name' => 'Agreement Seller']);
    $buyer = User::factory()->create();
    $product = checkoutOfferProduct($seller);
    $offer = checkoutAcceptedOffer($buyer, $seller, $product);

    Notification::fake();

    $response = $this->actingAs($buyer)->post(
        route('checkout.store', $product),
        checkoutOfferPayload(['offer_id' => $offer->id]),
    );

    $order = Order::query()->where('buyer_id', $buyer->id)->firstOrFail();
    $item = $order->items()->firstOrFail();

    $response->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('status', 'Order placed successfully.');

    expect($order->total_amount_minor)->toBe(75000)
        ->and($item->price_minor)->toBe(75000)
        ->and($item->product_title)->toBe('Checkout Offer Item')
        ->and($offer->fresh()->accepted_order_id)->toBe($order->id)
        ->and($product->fresh()->reservation_token)->toBe($order->order_number);

    Notification::assertSentTo($buyer, OrderPlacedNotification::class);
    Notification::assertSentTo($seller, NewOrderNotification::class);
});

test('normal buy now is blocked while an accepted offer hold is active', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = checkoutOfferProduct($seller);
    $offer = checkoutAcceptedOffer($buyer, $seller, $product);

    $this->actingAs($buyer)
        ->get(route('checkout.create', $product))
        ->assertRedirect(route('products.show', $product->slug))
        ->assertSessionHas('error', 'This item is no longer available.');

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), checkoutOfferPayload())
        ->assertRedirect(route('products.show', $product->slug))
        ->assertSessionHas('error', 'This item is no longer available.');

    expect(Order::count())->toBe(0)
        ->and($product->fresh()->reservation_token)->toBe($offer->checkout_hold_token);
});

test('replaying the same accepted offer checkout key returns the existing order', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = checkoutOfferProduct($seller);
    $offer = checkoutAcceptedOffer($buyer, $seller, $product);
    $payload = checkoutOfferPayload(['offer_id' => $offer->id]);

    $this->actingAs($buyer)->post(route('checkout.store', $product), $payload)->assertRedirect();
    $order = Order::query()->where('buyer_id', $buyer->id)->firstOrFail();

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), $payload)
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('status', 'This order was already placed.');

    expect(Order::count())->toBe(1);

    Notification::assertNotSentTo($buyer, OrderPlacedNotification::class);
    Notification::assertNotSentTo($seller, NewOrderNotification::class);
});

test('an offer checkout key cannot be replayed without the same offer', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = checkoutOfferProduct($seller);
    $offer = checkoutAcceptedOffer($buyer, $seller, $product);
    $key = (string) Str::uuid();

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), checkoutOfferPayload([
            'idempotency_key' => $key,
            'offer_id' => $offer->id,
        ]))
        ->assertRedirect();

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), checkoutOfferPayload([
            'idempotency_key' => $key,
        ]))
        ->assertConflict();

    expect(Order::count())->toBe(1);
});

test('an offer checkout key cannot be replayed for a different offer', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = checkoutOfferProduct($seller);
    $offer = checkoutAcceptedOffer($buyer, $seller, $product);
    $otherOffer = Offer::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->accepted()
        ->create(['amount_minor' => 70000]);
    $key = (string) Str::uuid();

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), checkoutOfferPayload([
            'idempotency_key' => $key,
            'offer_id' => $offer->id,
        ]))
        ->assertRedirect();

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), checkoutOfferPayload([
            'idempotency_key' => $key,
            'offer_id' => $otherOffer->id,
        ]))
        ->assertConflict();

    expect(Order::count())->toBe(1)
        ->and($offer->fresh()->accepted_order_id)->not->toBeNull()
        ->and($otherOffer->fresh()->accepted_order_id)->toBeNull();
});

test('pending, rejected, and foreign offers cannot be used for checkout', function (string $state) {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $otherBuyer = User::factory()->create();
    $product = checkoutOfferProduct($seller);
    $offer = Offer::factory()
        ->for($state === 'foreign' ? $otherBuyer : $buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->create(['status' => $state === 'pending' ? Offer::STATUS_PENDING : Offer::STATUS_REJECTED]);

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), checkoutOfferPayload(['offer_id' => $offer->id]))
        ->assertConflict();

    expect(Order::count())->toBe(0);
})->with(['pending', 'rejected', 'foreign']);

test('offer checkout cannot be used by the product owner', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = checkoutOfferProduct($seller);
    $offer = checkoutAcceptedOffer($buyer, $seller, $product);

    $this->actingAs($seller)
        ->post(route('checkout.store', $product), checkoutOfferPayload(['offer_id' => $offer->id]))
        ->assertForbidden()
        ->assertSee('Sellers cannot buy their own products.');

    expect(Order::count())->toBe(0);
});
