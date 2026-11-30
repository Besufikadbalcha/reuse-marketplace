<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

const MESSAGE_IMAGE_TEST_TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=';

/**
 * @return array{conversation: Conversation, message: Message, buyer: User, seller: User}
 */
function messageImageFixture(): array
{
    $buyer = User::factory()->create();
    $seller = User::factory()->create();
    $conversation = Conversation::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->create();

    $path = Message::ATTACHMENT_PATH_PREFIX.$conversation->id.'/'.$seller->id.'/00000000-0000-4000-8000-000000000001.png';
    Storage::disk('local')->put($path, base64_decode(MESSAGE_IMAGE_TEST_TINY_PNG, true));

    $message = Message::factory()
        ->for($conversation)
        ->for($seller, 'sender')
        ->image($path)
        ->create();

    return [
        'conversation' => $conversation,
        'message' => $message,
        'buyer' => $buyer,
        'seller' => $seller,
    ];
}

test('participants can view a private message image with protective headers', function () {
    Storage::fake('local');

    ['conversation' => $conversation, 'message' => $message, 'buyer' => $buyer] = messageImageFixture();

    $response = $this->actingAs($buyer)
        ->get(route('messages.images.show', [$conversation, $message]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $cacheControl = (string) $response->headers->get('Cache-Control');

    expect($cacheControl)->toContain('private')
        ->and($cacheControl)->toContain('no-store')
        ->and($cacheControl)->toContain('max-age=0');
});

test('a non participant cannot view a private message image', function () {
    Storage::fake('local');

    ['conversation' => $conversation, 'message' => $message] = messageImageFixture();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->get(route('messages.images.show', [$conversation, $message]))
        ->assertNotFound();
});

test('a message image cannot be viewed through a different conversation', function () {
    Storage::fake('local');

    ['message' => $message, 'buyer' => $buyer, 'seller' => $seller] = messageImageFixture();
    $otherConversation = Conversation::factory()
        ->for($buyer, 'buyer')
        ->for($seller, 'seller')
        ->create();

    $this->actingAs($buyer)
        ->get(route('messages.images.show', [$otherConversation, $message]))
        ->assertNotFound();
});

test('a malformed private image path is rejected', function () {
    Storage::fake('local');

    ['conversation' => $conversation, 'message' => $message, 'buyer' => $buyer, 'seller' => $seller] = messageImageFixture();

    $message->forceFill([
        'attachment_path' => Message::ATTACHMENT_PATH_PREFIX.$conversation->id.'/'.$seller->id.'/../../secrets.png',
    ])->save();
    Storage::disk('local')->put('secrets.png', 'secret');

    $this->actingAs($buyer)
        ->get(route('messages.images.show', [$conversation, $message]))
        ->assertNotFound();
});

test('a missing private image file is rejected', function () {
    Storage::fake('local');

    ['conversation' => $conversation, 'message' => $message, 'buyer' => $buyer] = messageImageFixture();

    Storage::disk('local')->delete($message->attachment_path);

    $this->actingAs($buyer)
        ->get(route('messages.images.show', [$conversation, $message]))
        ->assertNotFound();
});
