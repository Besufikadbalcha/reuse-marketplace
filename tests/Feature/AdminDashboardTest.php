<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemStatusHistory;
use App\Models\Product;
use App\Models\ProductPromotion;
use App\Models\PromotionPackage;
use App\Models\PromotionPaymentSubmission;
use App\Models\Report;
use App\Models\SellerArchiveEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

test('guests are redirected from the admin dashboard', function () {
    $this->get(route('admin.dashboard.index'))
        ->assertRedirect(route('login'));
});

test('ordinary users cannot open the admin dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.dashboard.index'))
        ->assertForbidden();
});

test('administrators can open the admin dashboard', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->get(route('admin.dashboard.index'))
        ->assertOk()
        ->assertViewIs('admin.dashboard.index')
        ->assertSee(__('Overview'))
        ->assertSee(route('admin.products.index'));

    expect($response->viewData('metrics'))->toBe([
        'users' => ['total' => 1],
        'sellers' => ['active' => 0],
        'listings' => ['approved' => 0, 'pending' => 0, 'archived' => 0],
        'orders' => ['total' => 0, 'completed' => 0, 'completionRate' => '0%'],
        'promotions' => ['active' => 0, 'pending' => 0, 'revenue' => Product::formatMoney(0)],
        'reports' => ['openProducts' => 0],
        'disputes' => ['unresolved' => 0],
    ]);
});

test('it calculates dashboard metrics with the agreed definitions', function () {
    $this->travelTo(Carbon::parse('2026-11-27 12:00:00'));

    $admin = User::factory()->admin()->create();
    User::factory()->admin()->archived()->create();
    $seller = User::factory()->create();
    $archivedSeller = User::factory()->archived()->create();
    $buyer = User::factory()->create();

    $approvedListing = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Dashboard Approved']);
    $pendingListing = Product::factory()->for($seller, 'seller')->create(['title' => 'Dashboard Pending']);
    Product::factory()->for($seller, 'seller')->approved()->archived()->create(['title' => 'Dashboard Archived']);
    Product::factory()->for($seller, 'seller')->approved()->sellerArchived()->create(['title' => 'Dashboard Seller Archived']);
    Product::factory()->for($archivedSeller, 'seller')->approved()->create(['title' => 'Dashboard Archived Seller Listing']);
    $activePromotionListing = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Dashboard Active Promotion']);
    $approvedPromotionListing = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Dashboard Approved Promotion']);

    $completedOrderOne = Order::factory()->for($buyer, 'buyer')->completed()->create(['order_number' => 'RM-DASHCOMP01']);
    OrderItem::factory()->for($completedOrderOne)->for($approvedListing, 'product')->completedForSeller()->create(['price_minor' => 5000]);
    OrderItem::factory()->for($completedOrderOne)->for($pendingListing, 'product')->completedForSeller()->create(['price_minor' => 3000]);
    $completedOrderTwo = Order::factory()->for($buyer, 'buyer')->completed()->create(['order_number' => 'RM-DASHCOMP02']);
    OrderItem::factory()->for($completedOrderTwo)->for($approvedListing, 'product')->completedForSeller()->create(['price_minor' => 7000]);
    $confirmedOrder = Order::factory()->for($buyer, 'buyer')->confirmed()->create(['order_number' => 'RM-DASHCONF01']);
    Order::factory()->for($buyer, 'buyer')->create(['order_number' => 'RM-DASHPEND01']);
    Order::factory()->for($buyer, 'buyer')->cancelled()->create(['order_number' => 'RM-DASHCXLL01']);

    OrderItem::factory()->for($confirmedOrder)->for($approvedListing, 'product')->create([
        'fulfillment_status' => OrderItem::FULFILLMENT_DISPUTED,
        'buyer_disputed_at' => now(),
        'dispute_resolved_at' => null,
    ]);
    OrderItem::factory()->for($confirmedOrder)->for($activePromotionListing, 'product')->create([
        'fulfillment_status' => OrderItem::FULFILLMENT_DISPUTED,
        'buyer_disputed_at' => now()->subDay(),
        'dispute_resolved_at' => now(),
    ]);

    DB::table('product_reports')->insert([
        [
            'reporter_id' => $buyer->id,
            'product_id' => $approvedListing->id,
            'reported_user_id' => null,
            'reason' => Report::REASON_OTHER,
            'status' => Report::STATUS_OPEN,
            'resolution' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'open_token' => 'product:'.$approvedListing->id,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'reporter_id' => $buyer->id,
            'product_id' => null,
            'reported_user_id' => $seller->id,
            'reason' => Report::REASON_OTHER,
            'status' => Report::STATUS_OPEN,
            'resolution' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'open_token' => 'seller:'.$seller->id,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'reporter_id' => $buyer->id,
            'product_id' => $approvedListing->id,
            'reported_user_id' => null,
            'reason' => Report::REASON_OTHER,
            'status' => Report::STATUS_REVIEWED,
            'resolution' => Report::RESOLUTION_REVIEWED,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'open_token' => 'reviewed-product:'.$approvedListing->id,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $basicPackage = PromotionPackage::factory()->basic()->create(['price_minor' => 1000]);
    $standardPackage = PromotionPackage::factory()->standard()->create(['price_minor' => 2000]);
    $premiumPackage = PromotionPackage::factory()->premium()->create(['price_minor' => 3000]);

    ProductPromotion::factory()->for($seller, 'seller')->for($activePromotionListing, 'product')
        ->for($basicPackage, 'package')->active()->create();

    $pendingPromotion = ProductPromotion::factory()->for($seller, 'seller')->for($pendingListing, 'product')
        ->for($basicPackage, 'package')->paymentPending()->create();
    PromotionPaymentSubmission::factory()->for($pendingPromotion, 'promotion')->create([
        'attempt' => 1,
        'reviewed_by' => null,
    ]);

    $approvedPromotion = ProductPromotion::factory()->for($seller, 'seller')->for($approvedPromotionListing, 'product')
        ->for($standardPackage, 'package')->paymentPending()->create();
    PromotionPaymentSubmission::factory()->for($approvedPromotion, 'promotion')->approved()->create([
        'attempt' => 1,
        'reviewed_by' => $admin->id,
    ]);

    $creditPromotion = ProductPromotion::factory()->for($seller, 'seller')->for($approvedPromotionListing, 'product')
        ->for($premiumPackage, 'package')->creditFunded()->expired()->create();
    PromotionPaymentSubmission::factory()->for($creditPromotion, 'promotion')->approved()->create([
        'attempt' => 1,
        'reviewed_by' => $admin->id,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.dashboard.index'))
        ->assertOk();

    expect($response->viewData('metrics'))->toBe([
        'users' => ['total' => 5],
        'sellers' => ['active' => 2],
        'listings' => ['approved' => 3, 'pending' => 1, 'archived' => 2],
        'orders' => ['total' => 5, 'completed' => 2, 'completionRate' => '50%'],
        'promotions' => [
            'active' => 1,
            'pending' => 1,
            'revenue' => Product::formatMoney(2000),
        ],
        'reports' => ['openProducts' => 1],
        'disputes' => ['unresolved' => 1],
    ]);
});

test('recent activity uses existing audit sources without exposing private contact or payment details', function () {
    $this->travelTo(Carbon::parse('2026-11-27 12:00:00'));

    $admin = User::factory()->admin()->create(['name' => 'Dashboard Admin']);
    $seller = User::factory()->create(['name' => 'Private Seller', 'email' => 'private-seller@example.test']);
    $buyer = User::factory()->create();

    $product = Product::factory()->for($seller, 'seller')->approved()->create(['title' => 'Dashboard Activity Item']);

    SellerArchiveEvent::query()->create([
        'seller_id' => $seller->id,
        'actor_id' => $admin->id,
        'action' => SellerArchiveEvent::ACTION_ARCHIVE,
        'reason' => 'Test archive',
        'listings_affected' => 1,
        'listings_restored' => 0,
        'metadata' => null,
    ]);

    $order = Order::factory()->for($buyer, 'buyer')->cashOnDelivery()->create([
        'order_number' => 'RM-DASHACT001',
        'contact_phone' => '+251911223344',
        'delivery_address' => 'Private Address 12',
    ]);
    $orderItem = OrderItem::factory()->for($order)->for($product, 'product')->create();

    OrderItemStatusHistory::query()->create([
        'order_id' => $order->id,
        'order_item_id' => $orderItem->id,
        'actor_id' => $admin->id,
        'actor_role' => 'admin',
        'from_status' => OrderItem::FULFILLMENT_CONFIRMED,
        'to_status' => OrderItem::FULFILLMENT_READY_FOR_PICKUP,
        'note' => 'Private status note',
        'metadata' => null,
    ]);

    DB::table('product_reports')->insert([
        'reporter_id' => $buyer->id,
        'product_id' => $product->id,
        'reported_user_id' => null,
        'reason' => Report::REASON_OTHER,
        'explanation' => 'Private report explanation',
        'status' => Report::STATUS_REVIEWED,
        'resolution' => Report::RESOLUTION_REVIEWED,
        'review_note' => 'Private review note',
        'reviewed_by' => $admin->id,
        'reviewed_at' => now(),
        'open_token' => 'reviewed-product:'.$product->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $basicPackage = PromotionPackage::factory()->basic()->create(['price_minor' => 1500]);
    $promotion = ProductPromotion::factory()->for($seller, 'seller')->for($product, 'product')
        ->for($basicPackage, 'package')->paymentPending()->create();
    PromotionPaymentSubmission::factory()->for($promotion, 'promotion')->approved()->create([
        'attempt' => 1,
        'reviewed_by' => $admin->id,
        'transaction_reference' => 'TXN-PRIVATE-SECRET',
        'transaction_details' => 'Private transaction details',
        'proof_path' => 'promotion-payment-proofs/private-secret.jpg',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.dashboard.index'))
        ->assertOk();

    $labels = collect($response->viewData('recentActivity'))->pluck('label')->all();

    expect($labels)
        ->toContain(__('Seller archived'))
        ->toContain(__('Order status changed'))
        ->toContain(__('Report reviewed'))
        ->toContain(__('Payment approved'));

    $response
        ->assertDontSee('private-seller@example.test')
        ->assertDontSee('+251911223344')
        ->assertDontSee('Private Address 12')
        ->assertDontSee('TXN-PRIVATE-SECRET')
        ->assertDontSee('Private transaction details')
        ->assertDontSee('promotion-payment-proofs/private-secret.jpg')
        ->assertDontSee('Private report explanation')
        ->assertDontSee('Private review note')
        ->assertDontSee('Private status note');
});
