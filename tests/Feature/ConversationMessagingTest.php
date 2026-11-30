<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Notifications\NewMessageNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

const MESSAGE_TEST_TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=';

function messageTestPng(string $name = 'photo.png'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, base64_decode(MESSAGE_TEST_TINY_PNG, true));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function messageSellerProduct(User $seller, array $attributes = []): Product
{
    return Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->create(array_merge(['title' => 'Message Seller Item'], $attributes));
}

test('a buyer can start one conversation from a product page', function () {
    $seller = User::factory()->create(['name' => 'Messageable Seller']);
    $buyer = User::factory()->create();
    $product = messageSellerProduct($seller);

    $this->actingAs($buyer)
        ->get(route('products.show', $product->slug))
        ->assertOk()
        ->assertSee('Message seller');

    $this->actingAs($buyer)
        ->post(route('conversations.store', $product))
        ->assertRedirect();

    $conversation = Conversation::query()->firstOrFail();

    expect($conversation->buyer_id)->toBe($buyer->id)
        ->and($conversation->seller_id)->toBe($seller->id)
        ->and($conversation->product_id)->toBe($product->id);

    $this->actingAs($buyer)
        ->post(route('conversations.store', $product))
        ->assertRedirect();

    expect(Conversation::query()->count())->toBe(1);
});

test('a seller cannot start a conversation with themselves', function () {
    $seller = User::factory()->create();
    $product = messageSellerProduct($seller);

    $this->actingAs($seller)
        ->post(route('conversations.store', $product))
        ->assertForbidden();

    expect(Conversation::query()->count())->toBe(0);
});

test('a buyer cannot start a new conversation about an archived product', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->archived()
        ->create();

    $this->actingAs($buyer)
        ->post(route('conversations.store', $product))
        ->assertForbidden();

    expect(Conversation::query()->count())->toBe(0);
});

test('an archived product can still be discussed through the buyer order', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $product = Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->archived()
        ->create(['title' => 'Archived Ordered Item']);
    $order = Order::factory()->for($buyer, 'buyer')->create();

    OrderItem::factory()
        ->for($order)
        ->for($product, 'product')
        ->create(['product_title' => 'Archived Ordered Item']);

    expect(Order::query()
        ->whereKey($order->id)
        ->where('buyer_id', $buyer->id)
        ->whereHas('items', fn ($query) => $query->where('product_id', $product->id))
        ->exists())->toBeTrue();

    $this->actingAs($buyer)
        ->post(route('conversations.store', $product), ['order_id' => $order->id])
        ->assertRedirect();

    $conversation = Conversation::query()->firstOrFail();

    expect($conversation->order_id)->toBe($order->id);
});

test('a buyer cannot use another buyer order to discuss an unavailable product', function () {
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $otherBuyer = User::factory()->create();
    $product = Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->archived()
        ->create();
    $order = Order::factory()->for($otherBuyer, 'buyer')->create();

    OrderItem::factory()->for($order)->for($product, 'product')->create();

    $this->actingAs($buyer)
        ->post(route('conversations.store', $product), ['order_id' => $order->id])
        ->assertForbidden();

    expect(Conversation::query()->count())->toBe(0);
});

test('only participants can view conversations', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create(['name' => 'Conversation Seller']);
    $outsider = User::factory()->create();
    $product = messageSellerProduct($seller);
    $conversation = Conversation::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->create(['last_message_at' => now()]);

    $this->actingAs($outsider)
        ->get(route('conversations.index'))
        ->assertOk()
        ->assertDontSee($product->title);

    $this->actingAs($outsider)
        ->get(route('conversations.show', $conversation))
        ->assertNotFound();

    $this->actingAs($buyer)
        ->get(route('conversations.show', $conversation))
        ->assertOk()
        ->assertSee($seller->name);
});

test('opening a conversation marks unread messages as read', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    $product = messageSellerProduct($seller);
    $conversation = Conversation::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->create(['last_message_at' => now()]);

    Message::factory()
        ->for($conversation)
        ->for($seller, 'sender')
        ->create(['body' => 'Unread seller note']);

    $this->actingAs($buyer)
        ->get(route('conversations.index'))
        ->assertOk()
        ->assertSee('data-unread-messages-count="1"', false);

    $this->actingAs($buyer)
        ->get(route('conversations.show', $conversation))
        ->assertOk()
        ->assertSee('Unread seller note');

    expect($conversation->messages()->whereNull('read_at')->count())->toBe(0);

    $this->actingAs($buyer)
        ->get(route('conversations.index'))
        ->assertOk()
        ->assertDontSee('data-unread-messages-count=', false);
});

test('a message must contain text or an image', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    $conversation = Conversation::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->create();

    $this->actingAs($buyer)
        ->post(route('messages.store', $conversation), ['body' => '   '])
        ->assertSessionHasErrors('body');

    expect($conversation->messages()->count())->toBe(0);
});

test('a private image message is stored and notifies the recipient', function () {
    Storage::fake('local');
    Notification::fake();

    $buyer = User::factory()->create(['name' => 'Image Buyer']);
    $seller = User::factory()->create();
    $product = messageSellerProduct($seller);
    $conversation = Conversation::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->for($product)
        ->create();

    $this->actingAs($buyer)
        ->post(route('messages.store', $conversation), ['attachment' => messageTestPng()])
        ->assertRedirect(route('conversations.show', $conversation));

    $message = $conversation->messages()->firstOrFail();

    expect($message->hasAttachment())->toBeTrue()
        ->and($message->isPrivateImagePath($conversation->id, $buyer->id))->toBeTrue()
        ->and($conversation->fresh()->last_message_at)->not->toBeNull();

    Storage::disk('local')->assertExists($message->attachment_path);

    Notification::assertSentTo($seller, NewMessageNotification::class, function (NewMessageNotification $notification) use ($conversation): bool {
        return $notification->params['conversation'] === $conversation->id
            && $notification->url === route('conversations.show', $conversation);
    });
    Notification::assertNotSentTo($buyer, NewMessageNotification::class);
});

test('unread message notifications are deduplicated until they are read', function () {
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    $conversation = Conversation::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->create();

    $this->actingAs($buyer)->post(route('messages.store', $conversation), ['body' => 'First note'])->assertRedirect();
    $this->actingAs($buyer)->post(route('messages.store', $conversation), ['body' => 'Second note'])->assertRedirect();

    $unreadNotifications = $seller->unreadNotifications()
        ->where('data->params->conversation', $conversation->id)
        ->count();

    expect($unreadNotifications)->toBe(1);

    $seller->unreadNotifications()->first()->markAsRead();

    $this->actingAs($buyer)->post(route('messages.store', $conversation), ['body' => 'Third note'])->assertRedirect();

    expect($seller->notifications()->where('type', NewMessageNotification::class)->count())->toBe(2);
});

test('message posting is rate limited', function () {
    Notification::fake();

    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    $conversation = Conversation::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->create();

    for ($attempt = 1; $attempt <= 10; $attempt++) {
        $this->actingAs($buyer)
            ->post(route('messages.store', $conversation), ['body' => 'Message '.$attempt])
            ->assertRedirect();
    }

    $this->actingAs($buyer)
        ->post(route('messages.store', $conversation), ['body' => 'Too many messages'])
        ->assertStatus(429);
});
