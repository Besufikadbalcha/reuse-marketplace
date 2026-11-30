<?php

use App\Models\Favorite;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;

test('guests are redirected to login from favorite pages and actions', function (string $method, string $routeName) {
    $product = Product::factory()->approved()->create();

    $url = $routeName === 'favorites.index'
        ? route($routeName)
        : route($routeName, $product);

    $this->{$method}($url)->assertRedirect(route('login'));
})->with([
    'favorites page' => ['get', 'favorites.index'],
    'favorite action' => ['post', 'products.favorite'],
    'unfavorite action' => ['delete', 'products.unfavorite'],
]);

test('an authenticated buyer can favorite an available product and sees it on the favorites page', function () {
    $buyer = User::factory()->create();
    $product = Product::factory()->approved()->create(['title' => 'Favorite Bicycle']);

    $response = $this->actingAs($buyer)
        ->from(route('products.show', $product->slug))
        ->post(route('products.favorite', $product));

    $response->assertRedirect()
        ->assertSessionHas('status', 'Added to favorites.')
        ->assertSessionHas('status_key', 'favorite_added');

    $this->assertDatabaseHas('product_favorites', [
        'user_id' => $buyer->id,
        'product_id' => $product->id,
    ]);

    expect($product->fresh()->favoritesCount())->toBe(1);

    $this->actingAs($buyer)
        ->get(route('favorites.index'))
        ->assertOk()
        ->assertViewHas('favorites')
        ->assertSee('Favorite Bicycle');
});

test('a seller cannot favorite their own product', function () {
    $seller = User::factory()->create();
    $product = Product::factory()->for($seller, 'seller')->approved()->create();

    $this->actingAs($seller)
        ->post(route('products.favorite', $product))
        ->assertNotFound();

    $this->assertDatabaseMissing('product_favorites', [
        'user_id' => $seller->id,
        'product_id' => $product->id,
    ]);
});

test('unavailable products cannot be favorited', function (callable $createProduct) {
    $buyer = User::factory()->create();
    $product = $createProduct();

    $this->actingAs($buyer)
        ->post(route('products.favorite', $product))
        ->assertNotFound();

    $this->assertDatabaseMissing('product_favorites', [
        'user_id' => $buyer->id,
        'product_id' => $product->id,
    ]);
})->with([
    'pending' => fn () => Product::factory()->create(['title' => 'Favorite Pending']),
    'rejected' => fn () => Product::factory()->rejected()->create(['title' => 'Favorite Rejected']),
    'archived' => fn () => Product::factory()->approved()->archived()->create(['title' => 'Favorite Archived']),
    'reserved' => function () {
        $product = Product::factory()->approved()->create(['title' => 'Favorite Reserved']);
        Product::query()->whereKey($product->id)->update(['reservation_token' => 'RM-FAVRES001']);

        return $product;
    },
    'sold' => function () {
        $product = Product::factory()->approved()->create(['title' => 'Favorite Sold']);
        $order = Order::factory()->for(User::factory()->create(), 'buyer')->create(['order_number' => 'RM-FAVSOLD01']);
        OrderItem::factory()->for($order)->for($product, 'product')->create();

        return $product;
    },
]);

test('favoriting the same product twice creates only one row', function () {
    $buyer = User::factory()->create();
    $product = Product::factory()->approved()->create();

    $this->actingAs($buyer)->post(route('products.favorite', $product))->assertRedirect();
    $this->actingAs($buyer)->post(route('products.favorite', $product))->assertRedirect();

    $this->assertDatabaseCount('product_favorites', 1)
        ->assertDatabaseHas('product_favorites', [
            'user_id' => $buyer->id,
            'product_id' => $product->id,
        ]);

    expect($product->fresh()->favoritesCount())->toBe(1);
});

test('unfavoriting is idempotent and updates the favorite count', function () {
    $buyer = User::factory()->create();
    $product = Product::factory()->approved()->create();
    Favorite::factory()->for($buyer, 'user')->for($product, 'product')->create();

    $this->actingAs($buyer)
        ->delete(route('products.unfavorite', $product))
        ->assertRedirect()
        ->assertSessionHas('status', 'Removed from favorites.')
        ->assertSessionHas('status_key', 'favorite_removed');

    $this->actingAs($buyer)
        ->delete(route('products.unfavorite', $product))
        ->assertRedirect();

    $this->assertDatabaseMissing('product_favorites', [
        'user_id' => $buyer->id,
        'product_id' => $product->id,
    ]);

    expect($product->fresh()->favoritesCount())->toBe(0);
});

test('the favorites page shows only the authenticated users saved products', function () {
    $buyer = User::factory()->create();
    $otherBuyer = User::factory()->create();

    $saved = Product::factory()->approved()->create(['title' => 'My Saved Lamp']);
    $otherSaved = Product::factory()->approved()->create(['title' => 'Other Saved Lamp']);

    Favorite::factory()->for($buyer, 'user')->for($saved, 'product')->create();
    Favorite::factory()->for($otherBuyer, 'user')->for($otherSaved, 'product')->create();

    $response = $this->actingAs($buyer)
        ->get(route('favorites.index'))
        ->assertOk()
        ->assertSee('My Saved Lamp')
        ->assertDontSee('Other Saved Lamp');

    expect($response->viewData('favorites')->getCollection()->pluck('product_id')->all())->toBe([$saved->id]);
});

test('an empty favorites page shows an empty state', function () {
    $buyer = User::factory()->create();
    Product::factory()->approved()->create(['title' => 'Unsaved Item']);

    $response = $this->actingAs($buyer)
        ->get(route('favorites.index'))
        ->assertOk()
        ->assertDontSee('Unsaved Item');

    expect($response->viewData('favorites')->getCollection())->toBeEmpty();
});

test('product cards and the detail page expose favorite actions for signed in buyers', function () {
    $buyer = User::factory()->create();
    $product = Product::factory()->approved()->create(['title' => 'Favoritable Item']);

    $this->actingAs($buyer)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Favoritable Item')
        ->assertSee(route('products.favorite', $product), false);

    Favorite::factory()->for($buyer, 'user')->for($product, 'product')->create();

    $this->actingAs($buyer)
        ->get(route('home'))
        ->assertOk()
        ->assertSee(route('products.unfavorite', $product), false);

    $this->actingAs($buyer)
        ->get(route('products.show', $product))
        ->assertOk()
        ->assertSee(route('products.unfavorite', $product), false);
});
