<?php

use App\Models\Conversation;
use App\Models\Favorite;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPromotion;
use App\Models\PromotionPackage;
use App\Models\User;
use Illuminate\Support\Carbon;

test('guests cannot view seller analytics', function () {
    $this->get(route('seller.analytics.index'))
        ->assertRedirect(route('login'));
});

test('it rejects invalid analytics date filters', function (array $query, string $field, string $message) {
    $this->actingAs(User::factory()->create())
        ->get(route('seller.analytics.index', $query))
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'unknown period' => [
        ['period' => 'yearly'],
        'period',
        'Select a valid date range.',
    ],
    'missing start date' => [
        ['period' => 'custom', 'to' => today()->toDateString()],
        'from',
        'The start date is required for a custom range.',
    ],
    'missing end date' => [
        ['period' => 'custom', 'from' => today()->subDay()->toDateString()],
        'to',
        'The end date is required for a custom range.',
    ],
    'invalid start date format' => [
        ['period' => 'custom', 'from' => '27-11-2026', 'to' => today()->toDateString()],
        'from',
        'Enter a valid start date in Y-m-d format.',
    ],
    'reversed range' => [
        ['period' => 'custom', 'from' => today()->toDateString(), 'to' => today()->subDay()->toDateString()],
        'from',
        'The start date must be on or before the end date.',
    ],
    'future end date' => [
        ['period' => 'custom', 'from' => today()->toDateString(), 'to' => today()->addDay()->toDateString()],
        'to',
        'The end date may not be in the future.',
    ],
    'range longer than one year' => [
        ['period' => 'custom', 'from' => today()->subDays(366)->toDateString(), 'to' => today()->toDateString()],
        'to',
        'The custom date range may not exceed 365 days.',
    ],
]);

test('it aggregates only the signed in sellers activity and applies the selected period', function () {
    $this->travelTo(Carbon::parse('2026-11-27 12:00:00'));

    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();
    $buyer = User::factory()->create();

    $chair = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Analytics Chair']);
    $lamp = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Analytics Lamp']);
    Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Analytics Active One']);
    Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Analytics Active Two']);
    Product::factory()->for($seller, 'seller')->create(['title' => 'Analytics Pending']);
    $archived = Product::factory()->for($seller, 'seller')->approved()->archived()->create(['title' => 'Analytics Archived']);
    $oldArchived = Product::factory()->for($seller, 'seller')->approved()->archived()->create(['title' => 'Analytics Old Archived']);
    $oldArchived->forceFill(['archived_at' => now()->subDays(40)])->saveQuietly();

    $completedOrder = Order::factory()->for($buyer, 'buyer')->completed()->create(['order_number' => 'RM-ANLYCOMP01']);
    OrderItem::factory()->for($completedOrder)->for($chair, 'product')
        ->completedForSeller()->create(['price_minor' => 5000, 'quantity' => 2]);
    OrderItem::factory()->for($completedOrder)->for($lamp, 'product')
        ->completedForSeller()->create(['price_minor' => 2500, 'quantity' => 1]);

    $confirmedOrder = Order::factory()->for($buyer, 'buyer')->confirmed()->create(['order_number' => 'RM-ANLYCONF01']);
    OrderItem::factory()->for($confirmedOrder)->for($chair, 'product')->create(['price_minor' => 8000]);

    $cancelledOrder = Order::factory()->for($buyer, 'buyer')->cancelled()->create(['order_number' => 'RM-ANLYCXL01']);
    OrderItem::factory()->for($cancelledOrder)->for($lamp, 'product')
        ->completedForSeller()->create(['price_minor' => 9000]);

    $oldCompletedOrder = Order::factory()->for($buyer, 'buyer')->completed()->create(['order_number' => 'RM-ANLYOLD01']);
    $oldCompletedOrder->forceFill(['created_at' => now()->subDays(45)])->saveQuietly();
    OrderItem::factory()->for($oldCompletedOrder)->for($chair, 'product')
        ->completedForSeller()->create(['price_minor' => 7000]);

    $otherProduct = Product::factory()->for($otherSeller, 'seller')->approved()->create();
    $otherOrder = Order::factory()->for($buyer, 'buyer')->completed()->create(['order_number' => 'RM-ANLYOTHR01']);
    OrderItem::factory()->for($otherOrder)->for($otherProduct, 'product')
        ->completedForSeller()->create(['price_minor' => 99999, 'quantity' => 9]);

    Favorite::factory()->for(User::factory(), 'user')->for($chair, 'product')->create();
    Favorite::factory()->for(User::factory(), 'user')->for($chair, 'product')->create();
    $oldFavorite = Favorite::factory()->for(User::factory(), 'user')->for($lamp, 'product')->create();
    $oldFavorite->forceFill(['created_at' => now()->subDays(45)])->saveQuietly();
    Favorite::factory()->for(User::factory(), 'user')->for($otherProduct, 'product')->create();

    $chairConversation = Conversation::factory()->for($buyer, 'buyer')->for($seller, 'seller')->for($chair, 'product')->create();
    Message::factory()->for($chairConversation, 'conversation')->create();
    Message::factory()->for($chairConversation, 'conversation')->create();
    $lampConversation = Conversation::factory()->for($buyer, 'buyer')->for($seller, 'seller')->for($lamp, 'product')->create();
    $oldMessage = Message::factory()->for($lampConversation, 'conversation')->create();
    $oldMessage->forceFill(['created_at' => now()->subDays(45)])->saveQuietly();
    $otherConversation = Conversation::factory()->for($buyer, 'buyer')->for($otherSeller, 'seller')->for($otherProduct, 'product')->create();
    Message::factory()->for($otherConversation, 'conversation')->create();

    $basicPackage = PromotionPackage::query()->create([
        'code' => PromotionPackage::CODE_BASIC,
        'name' => 'Basic Promotion',
        'price_minor' => 1000,
        'duration_days' => 3,
        'is_active' => true,
        'sort_order' => 1,
    ]);
    $standardPackage = PromotionPackage::query()->create([
        'code' => PromotionPackage::CODE_STANDARD,
        'name' => 'Standard Promotion',
        'price_minor' => 2000,
        'duration_days' => 7,
        'is_active' => true,
        'sort_order' => 2,
    ]);
    $premiumPackage = PromotionPackage::query()->create([
        'code' => PromotionPackage::CODE_PREMIUM,
        'name' => 'Premium Promotion',
        'price_minor' => 3000,
        'duration_days' => 14,
        'is_active' => true,
        'sort_order' => 3,
    ]);

    ProductPromotion::factory()->for($seller, 'seller')->for($chair, 'product')
        ->for($basicPackage, 'package')->active()->create();
    ProductPromotion::factory()->for($seller, 'seller')->for($lamp, 'product')
        ->for($standardPackage, 'package')->expired()->create();
    $oldPromotion = ProductPromotion::factory()->for($seller, 'seller')->for($lamp, 'product')
        ->for($premiumPackage, 'package')->expired()->create();
    $oldPromotion->forceFill(['created_at' => now()->subDays(45)])->saveQuietly();
    ProductPromotion::factory()->for($otherSeller, 'seller')->for($otherProduct, 'product')
        ->for($basicPackage, 'package')->active()->create();

    $response = $this->actingAs($seller)
        ->get(route('seller.analytics.index', ['period' => '30']))
        ->assertOk();

    expect($response->viewData('sales'))->toBe([
        'completedOrders' => 1,
        'completedSales' => 2,
        'pendingOrders' => 1,
        'cancelledOrders' => 1,
        'completedSalesValue' => Product::formatMoney(12500),
        'averageCompletedSaleValue' => Product::formatMoney(6250),
    ]);

    expect($response->viewData('listings'))->toBe([
        'active' => 2,
        'pending' => 1,
        'archived' => 1,
    ]);

    expect($response->viewData('favoriteProducts')->all())->toBe([
        ['id' => $chair->id, 'title' => 'Analytics Chair', 'count' => 2],
    ]);

    expect($response->viewData('messageProducts')->all())->toBe([
        ['id' => $chair->id, 'title' => 'Analytics Chair', 'count' => 2],
    ]);

    $promotions = $response->viewData('promotions');

    expect($promotions['active'])->toBe(1)
        ->and($promotions['expired'])->toBe(1)
        ->and($promotions['packages']->all())->toBe([
            ['code' => 'basic', 'count' => 1],
            ['code' => 'standard', 'count' => 1],
        ])
        ->and($promotions['products']->all())->toBe([
            ['id' => $chair->id, 'title' => 'Analytics Chair', 'promotions' => 1, 'completedSalesValue' => Product::formatMoney(10000)],
            ['id' => $lamp->id, 'title' => 'Analytics Lamp', 'promotions' => 1, 'completedSalesValue' => Product::formatMoney(2500)],
        ]);

    $allTimeResponse = $this->actingAs($seller)
        ->get(route('seller.analytics.index', ['period' => 'all']))
        ->assertOk();

    expect($allTimeResponse->viewData('sales'))->toBe([
        'completedOrders' => 2,
        'completedSales' => 3,
        'pendingOrders' => 1,
        'cancelledOrders' => 1,
        'completedSalesValue' => Product::formatMoney(19500),
        'averageCompletedSaleValue' => Product::formatMoney(6500),
    ]);

    expect($allTimeResponse->viewData('listings'))->toBe([
        'active' => 2,
        'pending' => 1,
        'archived' => 2,
    ]);

    expect($allTimeResponse->viewData('favoriteProducts')->all())->toBe([
        ['id' => $chair->id, 'title' => 'Analytics Chair', 'count' => 2],
        ['id' => $lamp->id, 'title' => 'Analytics Lamp', 'count' => 1],
    ]);

    expect($allTimeResponse->viewData('messageProducts')->all())->toBe([
        ['id' => $chair->id, 'title' => 'Analytics Chair', 'count' => 2],
        ['id' => $lamp->id, 'title' => 'Analytics Lamp', 'count' => 1],
    ]);

    $allTimePromotions = $allTimeResponse->viewData('promotions');

    expect($allTimePromotions['packages']->all())->toBe([
        ['code' => 'basic', 'count' => 1],
        ['code' => 'premium', 'count' => 1],
        ['code' => 'standard', 'count' => 1],
    ])
        ->and($allTimePromotions['products']->all())->toBe([
            ['id' => $lamp->id, 'title' => 'Analytics Lamp', 'promotions' => 2, 'completedSalesValue' => Product::formatMoney(2500)],
            ['id' => $chair->id, 'title' => 'Analytics Chair', 'promotions' => 1, 'completedSalesValue' => Product::formatMoney(17000)],
        ]);
});

test('it filters analytics by a custom date range', function () {
    $this->travelTo(Carbon::parse('2026-11-27 12:00:00'));

    $seller = User::factory()->create();
    $recentProduct = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Recent Favorite']);
    $oldProduct = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Old Favorite']);

    Favorite::factory()->for(User::factory(), 'user')->for($recentProduct, 'product')->create();
    $oldFavorite = Favorite::factory()->for(User::factory(), 'user')->for($oldProduct, 'product')->create();
    $oldFavorite->forceFill(['created_at' => now()->subDays(20)])->saveQuietly();

    $response = $this->actingAs($seller)
        ->get(route('seller.analytics.index', [
            'period' => 'custom',
            'from' => now()->subDays(6)->toDateString(),
            'to' => now()->toDateString(),
        ]))
        ->assertOk();

    expect($response->viewData('favoriteProducts')->all())->toBe([
        ['id' => $recentProduct->id, 'title' => 'Recent Favorite', 'count' => 1],
    ]);
});
