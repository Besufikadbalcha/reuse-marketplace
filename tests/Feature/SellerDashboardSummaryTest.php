<?php

use App\Models\Favorite;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPromotion;
use App\Models\User;

test('the seller listing dashboard summary counts the sellers active marketplace activity', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();

    $activeProduct = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Summary Active Item']);
    $reservedProduct = Product::factory()->for($seller, 'seller')->approved()->create();
    Product::query()->whereKey($reservedProduct->id)->update(['reservation_token' => 'RM-SUMMRES001']);
    Product::factory()->for($seller, 'seller')->create();
    $unavailableProduct = Product::factory()->for($seller, 'seller')->approved()->archived()->create();

    $confirmedOrder = Order::factory()->for($buyer, 'buyer')->confirmed()->create(['order_number' => 'RM-SUMMCONF01']);
    OrderItem::factory()->for($confirmedOrder)->for(
        Product::factory()->for($seller, 'seller')->approved()->create(),
        'product',
    )->confirmedForSeller($seller)->create();

    $completedOrder = Order::factory()->for($buyer, 'buyer')->completed()->create(['order_number' => 'RM-SUMMDONE01']);
    OrderItem::factory()->for($completedOrder)->for(
        Product::factory()->for($seller, 'seller')->approved()->create(),
        'product',
    )->completedForSeller($seller)->create();

    $cancelledOrder = Order::factory()->for($buyer, 'buyer')->cancelled()->create(['order_number' => 'RM-SUMMCXL01']);
    OrderItem::factory()->for($cancelledOrder)->for($unavailableProduct, 'product')->create();

    $favoriteProduct = Product::factory()->for($seller, 'seller')->approved()->archived()->create();
    Favorite::factory()->for(User::factory(), 'user')->for($favoriteProduct, 'product')->create();
    Favorite::factory()->for(User::factory(), 'user')->for($favoriteProduct, 'product')->create();

    ProductPromotion::factory()->for($seller, 'seller')->for($activeProduct, 'product')->active()->create();
    ProductPromotion::factory()->for($seller, 'seller')->for($reservedProduct, 'product')->paymentPending()->create();

    $response = $this->actingAs($seller)
        ->get(route('seller.products.index'))
        ->assertOk()
        ->assertViewHas('summary');

    expect($response->viewData('summary'))->toBe([
        'activeListings' => 1,
        'orders' => 2,
        'completedSales' => 1,
        'favoritesReceived' => 2,
        'activePromotions' => 1,
    ]);
});

test('the seller summary excludes activity belonging to other sellers', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();
    $otherProduct = Product::factory()->for($otherSeller, 'seller')->approved()->create();

    $order = Order::factory()->for(User::factory()->create(), 'buyer')->completed()->create(['order_number' => 'RM-SUMMOTHER01']);
    OrderItem::factory()->for($order)->for($otherProduct, 'product')->completedForSeller($otherSeller)->create();
    Favorite::factory()->for(User::factory()->create(), 'user')->for($otherProduct, 'product')->create();
    ProductPromotion::factory()->for($otherSeller, 'seller')->for($otherProduct, 'product')->active()->create();

    $response = $this->actingAs($seller)
        ->get(route('seller.products.index'))
        ->assertOk();

    expect($response->viewData('summary'))->toBe([
        'activeListings' => 0,
        'orders' => 0,
        'completedSales' => 0,
        'favoritesReceived' => 0,
        'activePromotions' => 0,
    ]);
});

test('summary cards remain visible when the seller filters their listings', function () {
    $seller = User::factory()->create();
    Product::factory()->for($seller, 'seller')->create(['title' => 'Summary Pending Item']);
    Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Summary Approved Item']);

    $response = $this->actingAs($seller)
        ->get(route('seller.products.index', ['status' => Product::STATUS_PENDING]))
        ->assertOk()
        ->assertSee('Summary Pending Item')
        ->assertDontSee('Summary Approved Item')
        ->assertSee(__('Active listings'))
        ->assertSee(__('Orders'))
        ->assertSee(__('Completed sales'))
        ->assertSee(__('Favorites received'))
        ->assertSee(__('Active promotions'));

    expect($response->viewData('summary'))->toHaveKeys([
        'activeListings',
        'orders',
        'completedSales',
        'favoritesReceived',
        'activePromotions',
    ]);
});
