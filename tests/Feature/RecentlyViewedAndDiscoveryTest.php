<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;

test('viewing products keeps the current product first and the session history capped at twelve', function () {
    $products = collect(range(1, 14))->map(fn (int $number): Product => Product::factory()->approved()->create([
        'title' => 'Tracked Item '.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
    ]));

    foreach ($products->take(13) as $product) {
        $this->get(route('products.show', $product))->assertOk();
    }

    expect(session('recently_viewed_products'))->toBe(
        $products->slice(1)->reverse()->values()->pluck('id')->all()
    );

    $this->get(route('products.show', $products[13]))->assertOk();

    expect(session('recently_viewed_products'))->toBe(
        $products->slice(2)->reverse()->values()->pluck('id')->all()
    );
});

test('recently viewed cards exclude products that are no longer available for purchase', function () {
    $current = Product::factory()->approved()->create(['title' => 'Current Discovery Item']);
    $available = Product::factory()->approved()->create(['title' => 'Still Available Item']);
    $reserved = Product::factory()->approved()->create(['title' => 'Reserved Viewed Item']);
    $sold = Product::factory()->approved()->create(['title' => 'Sold Viewed Item']);
    $pending = Product::factory()->create(['title' => 'Pending Viewed Item']);
    $archived = Product::factory()->approved()->archived()->create(['title' => 'Archived Viewed Item']);

    foreach ([$available, $reserved, $sold] as $product) {
        $this->get(route('products.show', $product))->assertOk();
    }

    $this->get(route('products.show', $pending->slug))->assertNotFound();
    $this->get(route('products.show', $archived->slug))->assertNotFound();

    Product::query()->whereKey($reserved->id)->update(['reservation_token' => 'RM-RECENT001']);
    $order = Order::factory()->for(User::factory()->create(), 'buyer')->create(['order_number' => 'RM-RECENTSOLD01']);
    OrderItem::factory()->for($order)->for($sold, 'product')->create();

    $response = $this->get(route('products.show', $current))
        ->assertOk()
        ->assertSee('Recently viewed')
        ->assertSee('Still Available Item')
        ->assertDontSee('Reserved Viewed Item')
        ->assertDontSee('Sold Viewed Item')
        ->assertDontSee('Pending Viewed Item')
        ->assertDontSee('Archived Viewed Item');

    expect(session('recently_viewed_products'))->toBe([
        $current->id,
        $sold->id,
        $reserved->id,
        $available->id,
    ])->and($response->viewData('recentlyViewed')->pluck('id')->all())->toBe([$available->id]);
});

test('similar products come only from the current products category', function () {
    $category = Category::factory()->create();
    $otherCategory = Category::factory()->create();

    $current = Product::factory()->for($category, 'category')->approved()->create([
        'title' => 'Current Category Item',
        'price_minor' => 100000,
        'condition' => Product::CONDITION_GOOD,
    ]);

    $sameCategory = Product::factory()->for($category, 'category')->approved()->create([
        'title' => 'Same Category Item',
        'price_minor' => 105000,
        'condition' => Product::CONDITION_GOOD,
    ]);
    $otherCategory = Product::factory()->for($otherCategory, 'category')->approved()->create([
        'title' => 'Different Category Item',
        'price_minor' => 101000,
        'condition' => Product::CONDITION_GOOD,
    ]);

    $response = $this->get(route('products.show', $current))
        ->assertOk()
        ->assertSee('Similar adverts')
        ->assertSee('Same Category Item')
        ->assertDontSee('Different Category Item');

    expect($response->viewData('similarProducts')->pluck('id')->all())->toBe([$sameCategory->id])
        ->and($response->viewData('similarProducts')->pluck('category_id')->unique()->all())->toBe([$category->id]);
});
