<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemStatusHistory;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderDisputeResolvedNotification;
use Illuminate\Support\Facades\Notification;

/**
 * @param  array<string, mixed>  $orderAttributes
 * @param  array<string, mixed>  $itemAttributes
 * @return array{buyer: User, seller: User, product: Product, order: Order, item: OrderItem}
 */
function adminOrderDisputeFixture(array $orderAttributes = [], array $itemAttributes = []): array
{
    $buyer = User::factory()->create();
    $seller = User::factory()->create(['name' => 'Dispute Seller']);
    $product = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Disputed Item']);
    $order = Order::factory()->for($buyer, 'buyer')->create(array_merge([
        'status' => Order::STATUS_CONFIRMED,
    ], $orderAttributes));
    $item = OrderItem::factory()
        ->for($order)
        ->for($product, 'product')
        ->create(array_merge([
            'fulfillment_status' => OrderItem::FULFILLMENT_DISPUTED,
            'buyer_disputed_at' => now()->subMinutes(5),
            'buyer_dispute_reason' => 'Item damaged',
        ], $itemAttributes));

    return ['buyer' => $buyer, 'seller' => $seller, 'product' => $product, 'order' => $order, 'item' => $item];
}

function adminOrderDisputeHistory(OrderItem $item, string $fromStatus): OrderItemStatusHistory
{
    return OrderItemStatusHistory::create([
        'order_id' => $item->order_id,
        'order_item_id' => $item->id,
        'actor_id' => $item->product?->seller_id,
        'actor_role' => 'buyer',
        'from_status' => $fromStatus,
        'to_status' => OrderItem::FULFILLMENT_DISPUTED,
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
}

test('admin can view orders and filter disputed orders', function () {
    $admin = User::factory()->admin()->create();
    $buyer = User::factory()->create();
    $seller = User::factory()->create();

    $product = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Disputed Item']);
    $order = Order::factory()->for($buyer, 'buyer')->create(['order_number' => 'RM-DISPUTE01', 'status' => Order::STATUS_CONFIRMED]);
    OrderItem::factory()->for($order)->for($product)->create([
        'product_title' => 'Disputed Item',
        'fulfillment_status' => OrderItem::FULFILLMENT_DISPUTED,
        'seller_status' => OrderItem::SELLER_STATUS_CONFIRMED,
        'buyer_disputed_at' => now(),
        'buyer_dispute_reason' => 'Item damaged',
    ]);

    $normalOrder = Order::factory()->for($buyer, 'buyer')->create(['order_number' => 'RM-NORMAL01']);
    OrderItem::factory()->for($normalOrder)->create();

    $this->actingAs($admin)
        ->get(route('admin.orders.index', ['disputed' => '1']))
        ->assertOk()
        ->assertSee('RM-DISPUTE01')
        ->assertDontSee('RM-NORMAL01');

    $this->actingAs($admin)
        ->get(route('admin.orders.show', $order))
        ->assertOk()
        ->assertSee('Disputed Item')
        ->assertSee('Item damaged')
        ->assertSee('Status history');
});

test('non admin cannot access admin order oversight', function () {
    $user = User::factory()->create();
    $order = Order::factory()->create();

    $this->actingAs($user)->get(route('admin.orders.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.orders.show', $order))->assertForbidden();
});

test('an admin can resolve a disputed item and restore its prior status', function () {
    $admin = User::factory()->admin()->create(['name' => 'Resolve Admin']);
    ['buyer' => $buyer, 'seller' => $seller, 'order' => $order, 'item' => $item] = adminOrderDisputeFixture();

    $item->forceFill(['seller_cash_received_at' => now()->subMinutes(2)])->save();
    adminOrderDisputeHistory($item, OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.orders.items.resolve-dispute', [$order, $item]), ['note' => '  Buyer and seller agreed.  '])
        ->assertRedirect(route('admin.orders.show', $order))
        ->assertSessionHas('status', 'Dispute resolved.');

    $freshItem = $item->fresh();

    expect($freshItem->fulfillmentStatus())->toBe(OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION)
        ->and($freshItem->buyer_disputed_at)->toBeNull()
        ->and($freshItem->buyer_dispute_reason)->toBe('Item damaged')
        ->and($freshItem->dispute_resolved_at)->not->toBeNull()
        ->and($freshItem->dispute_resolved_by)->toBe($admin->id)
        ->and($freshItem->dispute_resolution_note)->toBe('Buyer and seller agreed.')
        ->and($freshItem->canBuyerConfirmReceived())->toBeTrue()
        ->and($order->fresh()->status)->toBe(Order::STATUS_CONFIRMED);

    $resolutionHistory = OrderItemStatusHistory::query()
        ->where('order_item_id', $item->id)
        ->latest('id')
        ->firstOrFail();

    expect($resolutionHistory->from_status)->toBe(OrderItem::FULFILLMENT_DISPUTED)
        ->and($resolutionHistory->to_status)->toBe(OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION)
        ->and($resolutionHistory->actor_id)->toBe($admin->id)
        ->and($resolutionHistory->actor_role)->toBe('admin')
        ->and($resolutionHistory->note)->toBe('Buyer and seller agreed.')
        ->and($resolutionHistory->metadata['buyer_disputed_at'])->not->toBeNull()
        ->and($resolutionHistory->metadata['dispute_resolved_by'])->toBe($admin->id);

    Notification::assertSentTo($buyer, OrderDisputeResolvedNotification::class, function (OrderDisputeResolvedNotification $notification) use ($order): bool {
        return $notification->url === route('orders.show', $order);
    });
    Notification::assertSentTo($seller, OrderDisputeResolvedNotification::class, function (OrderDisputeResolvedNotification $notification) use ($order): bool {
        return $notification->url === route('seller.orders.show', $order);
    });

    $this->actingAs($admin)
        ->get(route('admin.orders.show', $order))
        ->assertOk()
        ->assertSee('Dispute resolution')
        ->assertSee('Buyer and seller agreed.')
        ->assertSee('Resolve Admin');
});

test('resolution restores the fulfillment status recorded before the dispute', function (string $priorStatus) {
    $admin = User::factory()->admin()->create();
    ['order' => $order, 'item' => $item] = adminOrderDisputeFixture();

    adminOrderDisputeHistory($item, $priorStatus);
    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.orders.items.resolve-dispute', [$order, $item]), ['note' => 'Restored.'])
        ->assertRedirect(route('admin.orders.show', $order));

    expect($item->fresh()->fulfillmentStatus())->toBe($priorStatus);
})->with([
    'confirmed' => [OrderItem::FULFILLMENT_CONFIRMED],
    'ready for pickup' => [OrderItem::FULFILLMENT_READY_FOR_PICKUP],
    'out for delivery' => [OrderItem::FULFILLMENT_OUT_FOR_DELIVERY],
    'awaiting buyer confirmation' => [OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION],
]);

test('resolution uses a safe fallback when the dispute history is missing', function (bool $cashRecorded, string $expectedStatus) {
    $admin = User::factory()->admin()->create();
    ['order' => $order, 'item' => $item] = adminOrderDisputeFixture();

    if ($cashRecorded) {
        $item->forceFill(['seller_cash_received_at' => now()->subMinutes(2)])->save();
    }

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.orders.items.resolve-dispute', [$order, $item]), ['note' => 'No history.'])
        ->assertRedirect(route('admin.orders.show', $order));

    expect($item->fresh()->fulfillmentStatus())->toBe($expectedStatus);
})->with([
    'awaiting buyer confirmation when cash was recorded' => [true, OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION],
    'confirmed when cash was not recorded' => [false, OrderItem::FULFILLMENT_CONFIRMED],
]);

test('a resolution note is required and limited to 1000 characters', function (string $note) {
    $admin = User::factory()->admin()->create();
    ['order' => $order, 'item' => $item] = adminOrderDisputeFixture();

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.orders.items.resolve-dispute', [$order, $item]), ['note' => $note])
        ->assertSessionHasErrors('note');

    expect($item->fresh()->dispute_resolved_at)->toBeNull()
        ->and($item->fresh()->fulfillmentStatus())->toBe(OrderItem::FULFILLMENT_DISPUTED)
        ->and(OrderItemStatusHistory::query()->where('order_item_id', $item->id)->count())->toBe(0);

    Notification::assertNothingSent();
})->with([
    'blank note' => ['   '],
    'overlong note' => [str_repeat('x', 1001)],
]);

test('a dispute can only be resolved once', function () {
    $admin = User::factory()->admin()->create();
    ['buyer' => $buyer, 'seller' => $seller, 'order' => $order, 'item' => $item] = adminOrderDisputeFixture();

    adminOrderDisputeHistory($item, OrderItem::FULFILLMENT_READY_FOR_PICKUP);
    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.orders.items.resolve-dispute', [$order, $item]), ['note' => 'Resolved once.'])
        ->assertRedirect(route('admin.orders.show', $order));

    Notification::assertSentToTimes($buyer, OrderDisputeResolvedNotification::class, 1);
    Notification::assertSentToTimes($seller, OrderDisputeResolvedNotification::class, 1);

    $historyCount = OrderItemStatusHistory::query()->where('order_item_id', $item->id)->count();

    $this->actingAs($admin)
        ->post(route('admin.orders.items.resolve-dispute', [$order, $item]), ['note' => 'Resolved again.'])
        ->assertConflict();

    expect(OrderItemStatusHistory::query()->where('order_item_id', $item->id)->count())->toBe($historyCount)
        ->and($item->fresh()->dispute_resolution_note)->toBe('Resolved once.');

    Notification::assertSentToTimes($buyer, OrderDisputeResolvedNotification::class, 1);
    Notification::assertSentToTimes($seller, OrderDisputeResolvedNotification::class, 1);
});

test('guests cannot resolve disputes', function () {
    ['order' => $order, 'item' => $item] = adminOrderDisputeFixture();

    adminOrderDisputeHistory($item, OrderItem::FULFILLMENT_CONFIRMED);
    Notification::fake();

    $this->post(route('admin.orders.items.resolve-dispute', [$order, $item]), ['note' => 'Unauthorized.'])
        ->assertRedirect(route('login'));

    expect($item->fresh()->fulfillmentStatus())->toBe(OrderItem::FULFILLMENT_DISPUTED)
        ->and($item->fresh()->dispute_resolved_at)->toBeNull();

    Notification::assertNothingSent();
});

test('non admins cannot resolve disputes', function () {
    $user = User::factory()->create();
    ['order' => $order, 'item' => $item] = adminOrderDisputeFixture();

    adminOrderDisputeHistory($item, OrderItem::FULFILLMENT_CONFIRMED);
    Notification::fake();

    $this->actingAs($user)
        ->post(route('admin.orders.items.resolve-dispute', [$order, $item]), ['note' => 'Unauthorized.'])
        ->assertForbidden();

    expect($item->fresh()->fulfillmentStatus())->toBe(OrderItem::FULFILLMENT_DISPUTED)
        ->and($item->fresh()->dispute_resolved_at)->toBeNull();

    Notification::assertNothingSent();
});

test('a dispute on a cancelled order cannot be resolved', function () {
    $admin = User::factory()->admin()->create();
    ['order' => $order, 'item' => $item] = adminOrderDisputeFixture(['status' => Order::STATUS_CANCELLED]);

    adminOrderDisputeHistory($item, OrderItem::FULFILLMENT_CONFIRMED);
    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.orders.items.resolve-dispute', [$order, $item]), ['note' => 'Cannot resolve.'])
        ->assertConflict();

    expect($item->fresh()->fulfillmentStatus())->toBe(OrderItem::FULFILLMENT_DISPUTED)
        ->and($item->fresh()->dispute_resolved_at)->toBeNull()
        ->and($order->fresh()->status)->toBe(Order::STATUS_CANCELLED)
        ->and(OrderItemStatusHistory::query()->where('order_item_id', $item->id)->count())->toBe(1);

    Notification::assertNothingSent();
});

test('a resolved dispute no longer appears in the unresolved dispute filter', function () {
    $admin = User::factory()->admin()->create();
    ['order' => $resolvedOrder, 'item' => $resolvedItem] = adminOrderDisputeFixture([
        'order_number' => 'RM-RESOLVED01',
    ]);
    ['order' => $openOrder] = adminOrderDisputeFixture([
        'order_number' => 'RM-OPEN01',
    ]);

    adminOrderDisputeHistory($resolvedItem, OrderItem::FULFILLMENT_CONFIRMED);
    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.orders.items.resolve-dispute', [$resolvedOrder, $resolvedItem]), ['note' => 'Resolved.'])
        ->assertRedirect(route('admin.orders.show', $resolvedOrder));

    $this->actingAs($admin)
        ->get(route('admin.orders.index', ['disputed' => '1']))
        ->assertOk()
        ->assertSee('RM-OPEN01')
        ->assertDontSee('RM-RESOLVED01');
});
