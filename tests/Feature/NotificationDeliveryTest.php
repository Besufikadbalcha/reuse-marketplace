<?php

use App\Models\Category;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ListingApprovedNotification;
use App\Notifications\ListingRejectedNotification;
use App\Notifications\ListingResubmittedForReviewNotification;
use App\Notifications\ListingSubmittedForReviewNotification;
use App\Notifications\NewOrderNotification;
use App\Notifications\OrderCancelledNotification;
use App\Notifications\OrderPlacedNotification;
use App\Notifications\ReportReviewedNotification;
use App\Notifications\ReportSubmittedNotification;
use App\Notifications\SellerItemCompletedNotification;
use App\Notifications\SellerItemConfirmedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function notificationCheckoutPayload(array $overrides = []): array
{
    return array_merge([
        'idempotency_key' => (string) Str::uuid(),
        'fulfillment_method' => Order::FULFILLMENT_PICKUP,
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function notificationListingPayload(Category $category, Location $location, array $overrides = []): array
{
    return array_merge([
        'title' => 'Notification Listing',
        'description' => 'A listing awaiting moderation review.',
        'price' => '125.00',
        'category_id' => $category->id,
        'location_id' => $location->id,
        'condition' => Product::CONDITION_GOOD,
        'images' => [UploadedFile::fake()->create('listing.jpg', 200, 'image/jpeg')],
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function notificationListingUpdatePayload(Product $product, array $overrides = []): array
{
    $product->loadMissing('images');

    return array_merge([
        'title' => $product->title,
        'description' => $product->description,
        'price' => number_format($product->price_minor / 100, 2, '.', ''),
        'category_id' => $product->category_id,
        'location_id' => $product->location_id,
        'condition' => $product->condition,
        'remove_images' => [],
        'image_order' => $product->images->pluck('id')->all(),
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $itemAttributes
 * @return array{order: Order, item: OrderItem, product: Product}
 */
function notificationSellerOrderFixture(User $seller, ?User $buyer = null, array $itemAttributes = []): array
{
    $product = Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->create(['title' => 'Notified Seller Item']);

    $order = Order::factory()
        ->for($buyer ?? User::factory(), 'buyer')
        ->create();

    $item = OrderItem::factory()
        ->for($order)
        ->for($product, 'product')
        ->create(array_merge([
            'product_title' => 'Notified Seller Item',
            'seller_status' => OrderItem::SELLER_STATUS_PENDING,
        ], $itemAttributes));

    return ['order' => $order, 'item' => $item, 'product' => $product];
}

test('checkout notifies the buyer and the seller', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    $product = Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->create(['title' => 'Notified Item']);

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), notificationCheckoutPayload())
        ->assertRedirect();

    $order = Order::query()->where('buyer_id', $buyer->id)->firstOrFail();

    Notification::assertSentTo($buyer, OrderPlacedNotification::class, function (OrderPlacedNotification $notification) use ($order): bool {
        return $notification->params['order'] === $order->order_number;
    });

    Notification::assertSentTo($seller, NewOrderNotification::class, function (NewOrderNotification $notification) use ($order, $product): bool {
        return $notification->params['order'] === $order->order_number
            && $notification->params['item'] === $product->title;
    });
});

test('a replayed checkout does not send notifications again', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    $product = Product::factory()->for($seller, 'seller')->approved()->create();
    $payload = notificationCheckoutPayload();

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), $payload)
        ->assertRedirect();

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('checkout.store', $product), $payload)
        ->assertRedirect();

    Notification::assertNotSentTo($buyer, OrderPlacedNotification::class);
    Notification::assertNotSentTo($seller, NewOrderNotification::class);
});

test('cancelling an order notifies the buyer once', function () {
    $buyer = User::factory()->create();
    $order = Order::factory()->for($buyer, 'buyer')->create();

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('orders.cancel', $order))
        ->assertRedirect();

    Notification::assertSentToTimes($buyer, OrderCancelledNotification::class, 1);

    $this->actingAs($buyer)
        ->post(route('orders.cancel', $order))
        ->assertConflict();

    Notification::assertSentToTimes($buyer, OrderCancelledNotification::class, 1);
});

test('seller confirm and complete transitions notify the buyer', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    ['order' => $order, 'item' => $item] = notificationSellerOrderFixture($seller, $buyer);

    Notification::fake();

    $this->actingAs($seller)
        ->post(route('seller.orders.confirm', [$order, $item]))
        ->assertRedirect();

    Notification::assertSentTo($buyer, SellerItemConfirmedNotification::class, function (SellerItemConfirmedNotification $notification) use ($order, $item): bool {
        return $notification->params['order'] === $order->order_number
            && $notification->params['item'] === $item->product_title
            && $notification->url === route('orders.show', $order);
    });

});

test('buyer confirming receipt notifies only the item seller with the seller order link', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    ['order' => $order, 'item' => $item] = notificationSellerOrderFixture($seller, $buyer, [
        'seller_status' => OrderItem::SELLER_STATUS_CONFIRMED,
        'fulfillment_status' => OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION,
        'seller_cash_received_at' => now()->subMinute(),
    ]);
    $order->forceFill(['status' => Order::STATUS_CONFIRMED])->save();

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('orders.items.confirm-received', [$order, $item]))
        ->assertRedirect(route('orders.show', $order));

    Notification::assertSentToTimes($seller, SellerItemCompletedNotification::class, 1);
    Notification::assertSentTo($seller, SellerItemCompletedNotification::class, function (SellerItemCompletedNotification $notification) use ($order, $item): bool {
        return $notification->params['order'] === $order->order_number
            && $notification->params['item'] === $item->product_title
            && $notification->url === route('seller.orders.show', $order);
    });
    Notification::assertNotSentTo($buyer, SellerItemCompletedNotification::class);
});

test('buyer confirming receipt in a multi seller order notifies only the confirmed item seller', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();
    $buyer = User::factory()->create();
    ['order' => $order, 'item' => $item] = notificationSellerOrderFixture($seller, $buyer, [
        'seller_status' => OrderItem::SELLER_STATUS_CONFIRMED,
        'fulfillment_status' => OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION,
        'seller_cash_received_at' => now()->subMinute(),
    ]);
    $order->forceFill(['status' => Order::STATUS_CONFIRMED])->save();

    $otherProduct = Product::factory()->for($otherSeller, 'seller')->approved()->create([
        'title' => 'Other Seller Completion Item',
    ]);
    OrderItem::factory()->for($order)->for($otherProduct, 'product')->create([
        'product_title' => $otherProduct->title,
        'seller_status' => OrderItem::SELLER_STATUS_CONFIRMED,
        'fulfillment_status' => OrderItem::FULFILLMENT_CONFIRMED,
    ]);

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('orders.items.confirm-received', [$order, $item]))
        ->assertRedirect(route('orders.show', $order));

    Notification::assertSentToTimes($seller, SellerItemCompletedNotification::class, 1);
    Notification::assertNotSentTo($otherSeller, SellerItemCompletedNotification::class);
    Notification::assertNotSentTo($buyer, SellerItemCompletedNotification::class);
});

test('invalid and disputed receipt confirmations do not notify the seller', function (array $itemAttributes) {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    ['order' => $order, 'item' => $item] = notificationSellerOrderFixture($seller, $buyer, $itemAttributes);
    $order->forceFill(['status' => Order::STATUS_CONFIRMED])->save();

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('orders.items.confirm-received', [$order, $item]))
        ->assertConflict();

    Notification::assertNothingSent();
})->with([
    'cash not recorded' => [[
        'seller_status' => OrderItem::SELLER_STATUS_CONFIRMED,
        'fulfillment_status' => OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION,
        'seller_cash_received_at' => null,
    ]],
    'buyer disputed' => [[
        'seller_status' => OrderItem::SELLER_STATUS_CONFIRMED,
        'fulfillment_status' => OrderItem::FULFILLMENT_DISPUTED,
        'seller_cash_received_at' => now()->subMinute(),
        'buyer_disputed_at' => now(),
        'buyer_dispute_reason' => 'Damaged',
    ]],
]);

test('repeated receipt confirmation does not duplicate the seller notification', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    ['order' => $order, 'item' => $item] = notificationSellerOrderFixture($seller, $buyer, [
        'seller_status' => OrderItem::SELLER_STATUS_CONFIRMED,
        'fulfillment_status' => OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION,
        'seller_cash_received_at' => now()->subMinute(),
    ]);
    $order->forceFill(['status' => Order::STATUS_CONFIRMED])->save();

    Notification::fake();

    $this->actingAs($buyer)
        ->post(route('orders.items.confirm-received', [$order, $item]))
        ->assertRedirect(route('orders.show', $order));

    Notification::assertSentToTimes($seller, SellerItemCompletedNotification::class, 1);

    $this->actingAs($buyer)
        ->post(route('orders.items.confirm-received', [$order, $item]))
        ->assertConflict();

    Notification::assertSentToTimes($seller, SellerItemCompletedNotification::class, 1);
    Notification::assertNotSentTo($buyer, SellerItemCompletedNotification::class);
});

test('a rejected seller transition does not notify the buyer', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    ['order' => $order, 'item' => $item] = notificationSellerOrderFixture($seller, $buyer, [
        'seller_status' => OrderItem::SELLER_STATUS_COMPLETED,
    ]);

    Notification::fake();

    $this->actingAs($seller)
        ->post(route('seller.orders.confirm', [$order, $item]))
        ->assertConflict();

    Notification::assertNotSentTo($buyer, SellerItemConfirmedNotification::class);
});

test('approving a listing notifies the seller', function () {
    $seller = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($seller, 'seller')->create(['title' => 'Approved Notification Item']);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.products.approve', $product))
        ->assertRedirect();

    Notification::assertSentTo($seller, ListingApprovedNotification::class, function (ListingApprovedNotification $notification) use ($product): bool {
        return $notification->params['title'] === $product->title;
    });
});

test('rejecting a listing notifies the seller with the reason', function () {
    $seller = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($seller, 'seller')->create(['title' => 'Rejected Notification Item']);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.products.reject', $product), [
            'rejection_reason' => 'Images are unclear.',
        ])
        ->assertRedirect();

    Notification::assertSentTo($seller, ListingRejectedNotification::class, function (ListingRejectedNotification $notification) use ($product): bool {
        return $notification->params['title'] === $product->title
            && $notification->params['reason'] === 'Images are unclear.';
    });
});

test('a repeated approval does not notify the seller again', function () {
    $seller = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($seller, 'seller')->approved()->create();

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.products.approve', $product))
        ->assertRedirect();

    Notification::assertNotSentTo($seller, ListingApprovedNotification::class);
});

test('a repeated rejection does not notify the seller again', function () {
    $seller = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($seller, 'seller')->create(['title' => 'Rejected Notification Item']);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.products.reject', $product), [
            'rejection_reason' => 'Images are unclear.',
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.products.reject', $product), [
            'rejection_reason' => 'Images are still unclear.',
        ])
        ->assertRedirect();

    Notification::assertSentToTimes($seller, ListingRejectedNotification::class, 1);
});

test('new listing submission notifies active admins with a moderation link', function () {
    Storage::fake('local');
    Storage::fake('public');

    $seller = User::factory()->create();
    $adminA = User::factory()->admin()->create();
    $adminB = User::factory()->admin()->create();
    $category = Category::factory()->create();
    $location = Location::query()->create(['name' => 'Notification Location '.Str::random(5), 'is_active' => true]);

    Notification::fake();

    $this->actingAs($seller)
        ->post(route('seller.products.store'), notificationListingPayload($category, $location, ['title' => 'Admin Review Item']))
        ->assertRedirect(route('seller.products.index'));

    $product = Product::query()->where('title', 'Admin Review Item')->firstOrFail();

    Notification::assertSentTo($adminA, ListingSubmittedForReviewNotification::class, function (ListingSubmittedForReviewNotification $notification) use ($product): bool {
        return $notification->params['title'] === $product->title
            && $notification->params['product_id'] === $product->id
            && $notification->url === route('admin.products.show', $product);
    });

    Notification::assertSentTo($adminB, ListingSubmittedForReviewNotification::class);
    Notification::assertNotSentTo($seller, ListingSubmittedForReviewNotification::class);
});

test('archived admins do not receive new listing submission notifications', function () {
    Storage::fake('local');
    Storage::fake('public');

    $seller = User::factory()->create();
    $activeAdmin = User::factory()->admin()->create();
    $archivedAdmin = User::factory()->admin()->create(['archived_at' => now()]);
    $category = Category::factory()->create();
    $location = Location::query()->create(['name' => 'Notification Location '.Str::random(5), 'is_active' => true]);

    Notification::fake();

    $this->actingAs($seller)
        ->post(route('seller.products.store'), notificationListingPayload($category, $location))
        ->assertRedirect(route('seller.products.index'));

    Notification::assertSentTo($activeAdmin, ListingSubmittedForReviewNotification::class);
    Notification::assertNotSentTo($archivedAdmin, ListingSubmittedForReviewNotification::class);
});

test('a resubmitted listing notifies active admins', function () {
    $seller = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Resubmitted Item']);
    ProductImage::factory()->for($product, 'product')->create();

    Notification::fake();

    $this->actingAs($seller)
        ->put(route('seller.products.update', $product), notificationListingUpdatePayload($product, [
            'title' => 'Resubmitted Item Updated',
        ]))
        ->assertRedirect(route('seller.products.show', $product));

    $product->refresh();

    Notification::assertSentTo($admin, ListingResubmittedForReviewNotification::class, function (ListingResubmittedForReviewNotification $notification) use ($product): bool {
        return $notification->params['product_id'] === $product->id
            && $notification->url === route('admin.products.show', $product);
    });
});

test('an ordinary pending listing edit does not notify admins again', function () {
    $seller = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($seller, 'seller')->create([
        'status' => Product::STATUS_PENDING,
        'title' => 'Pending Item',
    ]);
    ProductImage::factory()->for($product, 'product')->create();

    Notification::fake();

    $this->actingAs($seller)
        ->put(route('seller.products.update', $product), notificationListingUpdatePayload($product, [
            'title' => 'Pending Item Tweaked',
        ]))
        ->assertRedirect(route('seller.products.show', $product));

    Notification::assertNotSentTo($admin, ListingSubmittedForReviewNotification::class);
    Notification::assertNotSentTo($admin, ListingResubmittedForReviewNotification::class);
});

test('an admin-seller listing submission does not notify that same admin', function () {
    Storage::fake('local');
    Storage::fake('public');

    $adminSeller = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $category = Category::factory()->create();
    $location = Location::query()->create(['name' => 'Notification Location '.Str::random(5), 'is_active' => true]);

    Notification::fake();

    $this->actingAs($adminSeller)
        ->post(route('seller.products.store'), notificationListingPayload($category, $location, ['title' => 'Admin Seller Listing']))
        ->assertRedirect(route('seller.products.index'));

    Notification::assertSentTo($otherAdmin, ListingSubmittedForReviewNotification::class);
    Notification::assertNotSentTo($adminSeller, ListingSubmittedForReviewNotification::class);
    Notification::assertNotSentTo($adminSeller, ListingResubmittedForReviewNotification::class);
});

test('duplicate pending submission notifications are not created while an unread notification exists', function () {
    Storage::fake('local');
    Storage::fake('public');

    $seller = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();
    $location = Location::query()->create(['name' => 'Notification Location '.Str::random(5), 'is_active' => true]);

    $this->actingAs($seller)
        ->post(route('seller.products.store'), notificationListingPayload($category, $location, ['title' => 'Duplicate Pending Item']))
        ->assertRedirect(route('seller.products.index'));

    $product = Product::query()->where('title', 'Duplicate Pending Item')->firstOrFail();
    expect($admin->unreadNotifications()
        ->where('type', ListingSubmittedForReviewNotification::class)
        ->where('data->params->product_id', $product->id)
        ->count())->toBe(1);

    $this->actingAs($seller)
        ->put(route('seller.products.update', $product), notificationListingUpdatePayload($product, [
            'title' => 'Duplicate Pending Item Still Pending',
        ]))
        ->assertRedirect(route('seller.products.show', $product));

    expect($admin->unreadNotifications()
        ->whereIn('type', [ListingSubmittedForReviewNotification::class, ListingResubmittedForReviewNotification::class])
        ->where('data->params->product_id', $product->id)
        ->count())->toBe(1);
});

test('a later legitimate resubmission can notify again after the previous notification is read', function () {
    Storage::fake('local');
    Storage::fake('public');

    $seller = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Rereview Item']);
    $imagePath = 'seller-products/'.$seller->id.'/rereview.jpg';
    Storage::disk('local')->put($imagePath, 'image-content');
    ProductImage::factory()->for($product, 'product')->create(['path' => $imagePath, 'sort_order' => 0]);

    $this->actingAs($seller)
        ->put(route('seller.products.update', $product), notificationListingUpdatePayload($product, [
            'title' => 'Rereview Item First Edit',
        ]))
        ->assertRedirect(route('seller.products.show', $product));

    $notification = $admin->unreadNotifications()
        ->where('type', ListingResubmittedForReviewNotification::class)
        ->where('data->params->product_id', $product->id)
        ->firstOrFail();
    $notification->markAsRead();

    $approver = User::factory()->admin()->create();
    $fresh = $product->fresh()->loadMissing(['images', 'seller']);
    $this->actingAs($approver)
        ->post(route('admin.products.approve', $fresh))
        ->assertRedirect(route('admin.products.index'));

    Notification::fake();

    $this->actingAs($seller)
        ->put(route('seller.products.update', $product->fresh()), notificationListingUpdatePayload($product->fresh(), [
            'title' => 'Rereview Item Second Edit',
        ]))
        ->assertRedirect(route('seller.products.show', $product));

    Notification::assertSentTo($admin, ListingResubmittedForReviewNotification::class);
});

test('admins are not notified when seller updates do not submit a listing for moderation', function () {
    $seller = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $approvedProduct = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Approved Stable']);
    $pendingProduct = Product::factory()->for($seller, 'seller')->create([
        'status' => Product::STATUS_PENDING,
        'title' => 'Pending Stable',
    ]);
    ProductImage::factory()->for($approvedProduct, 'product')->create();
    ProductImage::factory()->for($pendingProduct, 'product')->create();

    Notification::fake();

    $this->actingAs($seller)
        ->put(route('seller.products.update', $approvedProduct), notificationListingUpdatePayload($approvedProduct))
        ->assertRedirect()
        ->assertSessionHas('status', 'No changes detected.');

    $this->actingAs($seller)
        ->put(route('seller.products.update', $pendingProduct), notificationListingUpdatePayload($pendingProduct, [
            'title' => 'Pending Stable Changed',
        ]))
        ->assertRedirect(route('seller.products.show', $pendingProduct));

    Notification::assertNotSentTo($admin, ListingSubmittedForReviewNotification::class);
    Notification::assertNotSentTo($admin, ListingResubmittedForReviewNotification::class);
});

test('submitting a product report notifies active admins with the exact report link', function () {
    $reporter = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->approved()->create(['title' => 'Reported Notification Lamp']);

    Notification::fake();

    $this->actingAs($reporter)
        ->post(route('reports.products.store', $product), [
            'reason' => Report::REASON_SPAM,
            'explanation' => 'Repeated listing.',
        ])
        ->assertRedirect();

    $report = Report::query()
        ->where('reporter_id', $reporter->id)
        ->where('product_id', $product->id)
        ->firstOrFail();

    Notification::assertSentTo($admin, ReportSubmittedNotification::class, function (ReportSubmittedNotification $notification) use ($report, $product): bool {
        return $notification->params['report_id'] === $report->id
            && $notification->params['target'] === $product->title
            && $notification->url === route('admin.reports.show', $report);
    });
    Notification::assertNotSentTo($reporter, ReportSubmittedNotification::class);
});

test('submitting a seller report notifies active admins with the exact report link', function () {
    $reporter = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->create(['name' => 'Reported Notification Seller']);

    Notification::fake();

    $this->actingAs($reporter)
        ->post(route('reports.sellers.store', $seller), [
            'reason' => Report::REASON_OTHER,
            'explanation' => 'Seller behavior needs review.',
        ])
        ->assertRedirect();

    $report = Report::query()
        ->where('reporter_id', $reporter->id)
        ->where('reported_user_id', $seller->id)
        ->firstOrFail();

    Notification::assertSentTo($admin, ReportSubmittedNotification::class, function (ReportSubmittedNotification $notification) use ($report, $seller): bool {
        return $notification->params['report_id'] === $report->id
            && $notification->params['target'] === $seller->name
            && $notification->url === route('admin.reports.show', $report);
    });
    Notification::assertNotSentTo($reporter, ReportSubmittedNotification::class);
});

test('archived admins and the reporting admin do not receive report notifications', function () {
    $reportingAdmin = User::factory()->admin()->create();
    $activeAdmin = User::factory()->admin()->create();
    $archivedAdmin = User::factory()->admin()->create(['archived_at' => now()]);
    $product = Product::factory()->approved()->create();

    Notification::fake();

    $this->actingAs($reportingAdmin)
        ->post(route('reports.products.store', $product), [
            'reason' => Report::REASON_SPAM,
            'explanation' => 'Repeated listing.',
        ])
        ->assertRedirect();

    Notification::assertSentTo($activeAdmin, ReportSubmittedNotification::class);
    Notification::assertNotSentTo($reportingAdmin, ReportSubmittedNotification::class);
    Notification::assertNotSentTo($archivedAdmin, ReportSubmittedNotification::class);
});

test('resubmitting a reviewed report notifies admins with the new report link', function () {
    $reporter = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->approved()->create();
    $originalReport = Report::factory()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
        'open_token' => 'product:'.$product->id,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $originalReport), [
            'resolution' => Report::RESOLUTION_REVIEWED,
            'note' => 'Reviewed the duplicate listing report.',
            'confirm_review' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $originalReport));

    Notification::fake();

    $this->actingAs($reporter)
        ->post(route('reports.products.store', $product), [
            'reason' => Report::REASON_SPAM,
            'explanation' => 'This listing is still duplicated.',
        ])
        ->assertRedirect();

    $newReport = Report::query()
        ->where('reporter_id', $reporter->id)
        ->where('product_id', $product->id)
        ->where('status', Report::STATUS_OPEN)
        ->firstOrFail();

    expect($newReport->id)->not->toBe($originalReport->id);

    Notification::assertSentToTimes($admin, ReportSubmittedNotification::class, 1);
    Notification::assertSentTo($admin, ReportSubmittedNotification::class, function (ReportSubmittedNotification $notification) use ($newReport): bool {
        return $notification->params['report_id'] === $newReport->id
            && $notification->url === route('admin.reports.show', $newReport);
    });
});

test('reviewing a report notifies the reporter with the outcome without exposing the internal note', function () {
    $reporter = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->approved()->create(['title' => 'Reported Outcome Lamp']);
    $report = Report::factory()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
    ]);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $report), [
            'resolution' => Report::RESOLUTION_ACTION_TAKEN,
            'note' => 'Internal moderation decision recorded today.',
            'confirm_review' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $report));

    Notification::assertSentTo($reporter, ReportReviewedNotification::class, function (ReportReviewedNotification $notification) use ($product, $reporter): bool {
        $data = json_encode($notification->toArray($reporter));

        return $notification->translationKey === 'Your report about :target was reviewed and moderation action was taken.'
            && $notification->params['target'] === $product->title
            && $notification->url === route('notifications.index')
            && is_string($data)
            && ! str_contains($data, 'Internal moderation decision recorded today.');
    });
    Notification::assertNotSentTo($admin, ReportReviewedNotification::class);
});

test('a repeated review does not notify the reporter again', function () {
    $reporter = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $report = Report::factory()->create(['reporter_id' => $reporter->id]);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $report), [
            'resolution' => Report::RESOLUTION_DISMISSED,
            'note' => 'The listing matched the description after inspection.',
            'confirm_review' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $report));

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $report), [
            'resolution' => Report::RESOLUTION_ACTION_TAKEN,
            'note' => 'A competing administrator tried to overwrite this decision.',
            'confirm_review' => '1',
        ])
        ->assertSessionHas('error', 'Another administrator has already reviewed this report.');

    Notification::assertSentToTimes($reporter, ReportReviewedNotification::class, 1);
});

test('dismissing a report notifies the reporter with the no action outcome without exposing the internal reason', function () {
    $reporter = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->approved()->create(['title' => 'Dismissed Outcome Lamp']);
    $report = Report::factory()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
    ]);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.reports.dismiss', $report), [
            'dismiss_reason' => 'Internal dismissal rationale that must stay private.',
            'confirm_dismiss' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $report));

    Notification::assertSentTo($reporter, ReportReviewedNotification::class, function (ReportReviewedNotification $notification) use ($product, $reporter): bool {
        $data = json_encode($notification->toArray($reporter));

        return $notification->translationKey === 'Your report about :target was reviewed and no action was taken.'
            && $notification->params['target'] === $product->title
            && $notification->url === route('notifications.index')
            && is_string($data)
            && ! str_contains($data, 'Internal dismissal rationale that must stay private.');
    });
    Notification::assertNotSentTo($admin, ReportReviewedNotification::class);
});

test('a repeated dismissal does not notify the reporter again', function () {
    $reporter = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $report = Report::factory()->create(['reporter_id' => $reporter->id]);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.reports.dismiss', $report), [
            'dismiss_reason' => 'The report did not identify a policy violation.',
            'confirm_dismiss' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $report));

    $this->actingAs($admin)
        ->post(route('admin.reports.dismiss', $report), [
            'dismiss_reason' => 'A competing administrator tried to overwrite the dismissal.',
            'confirm_dismiss' => '1',
        ])
        ->assertSessionHas('error', 'Another administrator has already reviewed this report.');

    Notification::assertSentToTimes($reporter, ReportReviewedNotification::class, 1);
});
