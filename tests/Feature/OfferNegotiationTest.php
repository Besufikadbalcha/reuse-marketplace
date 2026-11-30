<?php

use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OfferAcceptedNotification;
use App\Notifications\OfferCounteredNotification;
use App\Notifications\OfferRejectedNotification;
use App\Notifications\OfferSubmittedNotification;
use App\Notifications\OfferWithdrawnNotification;
use Illuminate\Support\Facades\Notification;

/**
 * @param  array<string, mixed>  $attributes
 */
function negotiationOfferProduct(User $seller, array $attributes = []): Product
{
    return Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->create(array_merge([
            'title' => 'Negotiation Item',
            'price_minor' => 100000,
        ], $attributes));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function negotiationOfferPayload(array $overrides = []): array
{
    return array_merge([
        'amount' => '750.00',
        'message' => 'Would you consider this price?',
    ], $overrides);
}

test('a buyer can make an offer and the seller is notified', function () {
    $seller = User::factory()->create(['name' => 'Offer Seller']);
    $buyer = User::factory()->create();
    $product = negotiationOfferProduct($seller);

    Notification::fake();

    $this->actingAs($buyer)
        ->get(route('offers.create', $product))
        ->assertOk()
        ->assertSee('Make an offer')
        ->assertSee('ETB 1,000.00');

    $this->actingAs($buyer)
        ->post(route('offers.store', $product), negotiationOfferPayload())
        ->assertRedirect();

    $offer = Offer::query()->firstOrFail();

    expect($offer->status)->toBe(Offer::STATUS_PENDING)
        ->and($offer->amount_minor)->toBe(75000)
        ->and($offer->buyer_id)->toBe($buyer->id)
        ->and($offer->seller_id)->toBe($seller->id)
        ->and($offer->author_id)->toBe($buyer->id)
        ->and($offer->recipient_id)->toBe($seller->id)
        ->and($offer->expires_at->greaterThan(now()->addDays(6)))->toBeTrue();

    Notification::assertSentTo($seller, OfferSubmittedNotification::class, function (OfferSubmittedNotification $notification) use ($offer): bool {
        return $notification->url === route('offers.show', $offer)
            && $notification->params['amount'] === $offer->formattedAmount();
    });
});

test('offer amounts must be valid and below the listed price', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = negotiationOfferProduct($seller);

    $this->actingAs($buyer)
        ->post(route('offers.store', $product), negotiationOfferPayload(['amount' => '1000.00']))
        ->assertSessionHasErrors(['amount' => 'Your offer must be lower than the listed price.']);

    $this->actingAs($buyer)
        ->post(route('offers.store', $product), negotiationOfferPayload(['amount' => '10.999']))
        ->assertSessionHasErrors('amount');

    $this->actingAs($buyer)
        ->post(route('offers.store', $product), negotiationOfferPayload(['amount' => '1000000.00']))
        ->assertSessionHasErrors('amount');

    expect(Offer::count())->toBe(0);
});

test('a buyer can only have one active negotiation chain per product', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = negotiationOfferProduct($seller);

    $this->actingAs($buyer)
        ->post(route('offers.store', $product), negotiationOfferPayload(['amount' => '800.00']))
        ->assertRedirect();

    $this->actingAs($buyer)
        ->post(route('offers.store', $product), negotiationOfferPayload(['amount' => '700.00']))
        ->assertConflict();

    expect(Offer::count())->toBe(1);
});

test('sellers cannot make offers on their own listings', function () {
    $seller = User::factory()->create();
    $product = negotiationOfferProduct($seller);

    $this->actingAs($seller)
        ->get(route('offers.create', $product))
        ->assertForbidden();

    $this->actingAs($seller)
        ->post(route('offers.store', $product), negotiationOfferPayload())
        ->assertForbidden();

    expect(Offer::count())->toBe(0);
});

test('a seller can counter an offer and the buyer can accept the counter', function () {
    $seller = User::factory()->create(['name' => 'Counter Seller']);
    $buyer = User::factory()->create(['name' => 'Counter Buyer']);
    $product = negotiationOfferProduct($seller);

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('offers.store', $product), negotiationOfferPayload(['amount' => '700.00']))
        ->assertRedirect();

    $original = Offer::query()->firstOrFail();

    $this->actingAs($seller)
        ->post(route('offers.counter', $original), negotiationOfferPayload(['amount' => '850.00']))
        ->assertRedirect();

    $counter = Offer::query()->whereKeyNot($original->id)->firstOrFail();

    expect($original->fresh()->status)->toBe(Offer::STATUS_COUNTERED)
        ->and($counter->status)->toBe(Offer::STATUS_AWAITING_BUYER)
        ->and($counter->parent_offer_id)->toBe($original->id)
        ->and($counter->author_id)->toBe($seller->id)
        ->and($counter->recipient_id)->toBe($buyer->id)
        ->and($counter->amount_minor)->toBe(85000);

    Notification::assertSentTo($buyer, OfferCounteredNotification::class);

    $this->actingAs($buyer)
        ->post(route('offers.accept', $counter))
        ->assertRedirect();

    expect($counter->fresh()->status)->toBe(Offer::STATUS_ACCEPTED)
        ->and($counter->fresh()->checkout_hold_token)->not->toBeNull()
        ->and($counter->fresh()->expires_at->greaterThan(now()->addMinutes(29)))->toBeTrue()
        ->and($product->fresh()->reservation_token)->toBe($counter->fresh()->checkout_hold_token);

    Notification::assertSentTo($seller, OfferAcceptedNotification::class);
});

test('a buyer can counter a seller counter', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = negotiationOfferProduct($seller);
    $offer = Offer::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->awaitingBuyer()
        ->create(['amount_minor' => 85000]);

    $this->actingAs($buyer)
        ->post(route('offers.counter', $offer), negotiationOfferPayload(['amount' => '800.00']))
        ->assertRedirect();

    $counter = Offer::query()->whereKeyNot($offer->id)->firstOrFail();

    expect($counter->status)->toBe(Offer::STATUS_PENDING)
        ->and($counter->author_id)->toBe($buyer->id)
        ->and($counter->recipient_id)->toBe($seller->id)
        ->and($counter->amount_minor)->toBe(80000);
});

test('seller counters must be above the buyer offer and at most the listed price', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = negotiationOfferProduct($seller);
    $offer = Offer::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->pending()
        ->create(['amount_minor' => 70000]);

    $this->actingAs($seller)
        ->post(route('offers.counter', $offer), negotiationOfferPayload(['amount' => '700.00']))
        ->assertSessionHasErrors('amount');

    $this->actingAs($seller)
        ->post(route('offers.counter', $offer), negotiationOfferPayload(['amount' => '1100.00']))
        ->assertSessionHasErrors('amount');

    expect(Offer::count())->toBe(1);
});

test('offers can be rejected or withdrawn by the correct participant', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = negotiationOfferProduct($seller);

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('offers.store', $product), negotiationOfferPayload())
        ->assertRedirect();

    $offer = Offer::query()->firstOrFail();

    $this->actingAs($seller)
        ->post(route('offers.reject', $offer))
        ->assertRedirect();

    expect($offer->fresh()->status)->toBe(Offer::STATUS_REJECTED);

    Notification::assertSentTo($buyer, OfferRejectedNotification::class);

    $withdrawable = Offer::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->pending()
        ->create();

    $this->actingAs($buyer)
        ->delete(route('offers.withdraw', $withdrawable))
        ->assertRedirect();

    expect($withdrawable->fresh()->status)->toBe(Offer::STATUS_WITHDRAWN);

    Notification::assertSentTo($seller, OfferWithdrawnNotification::class);
});

test('only participants can view offer details', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $outsider = User::factory()->create();
    $product = negotiationOfferProduct($seller);
    $offer = Offer::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->pending()
        ->create();

    $this->actingAs($outsider)
        ->get(route('offers.show', $offer))
        ->assertNotFound();

    $this->actingAs($outsider)
        ->post(route('offers.accept', $offer))
        ->assertForbidden();

    $this->actingAs($buyer)
        ->get(route('offers.show', $offer))
        ->assertOk()
        ->assertViewHas('canWithdraw', true)
        ->assertSee('Withdraw offer');

    $this->actingAs($seller)
        ->get(route('offers.show', $offer))
        ->assertOk()
        ->assertViewHas('canAccept', true)
        ->assertSee('Accept offer');
});

test('offer submission is rate limited', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = negotiationOfferProduct($seller);

    $this->actingAs($buyer);

    for ($attempt = 1; $attempt <= 10; $attempt++) {
        $this->post(route('offers.store', $product), negotiationOfferPayload(['amount' => '0.00']))
            ->assertSessionHasErrors('amount');
    }

    $this->post(route('offers.store', $product), negotiationOfferPayload())
        ->assertStatus(429);

    expect(Offer::count())->toBe(0);
});
