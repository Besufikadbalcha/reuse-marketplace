<?php

use App\Models\Conversation;
use App\Models\User;
use App\Policies\ConversationPolicy;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

function policyConversationUser(int $id): User
{
    $user = User::factory()->make(['name' => 'Policy User '.$id]);
    $user->forceFill(['id' => $id]);

    return $user;
}

function policyConversation(array $attributes = []): Conversation
{
    $conversation = new Conversation;
    $conversation->forceFill(array_merge([
        'buyer_id' => 1,
        'seller_id' => 2,
    ], $attributes));

    return $conversation;
}

test('conversation participants can list view and reply to their conversation', function () {
    $policy = new ConversationPolicy;
    $buyer = policyConversationUser(1);
    $seller = policyConversationUser(2);
    $conversation = policyConversation();

    expect($policy->viewAny($buyer))->toBeTrue()
        ->and($policy->view($buyer, $conversation))->toBeTrue()
        ->and($policy->sendMessage($buyer, $conversation))->toBeTrue()
        ->and($policy->view($seller, $conversation))->toBeTrue()
        ->and($policy->sendMessage($seller, $conversation))->toBeTrue();
});

test('an unrelated user cannot view or reply to a conversation', function () {
    $policy = new ConversationPolicy;
    $outsider = policyConversationUser(3);
    $conversation = policyConversation();

    expect($policy->viewAny($outsider))->toBeTrue()
        ->and($policy->view($outsider, $conversation))->toBeFalse()
        ->and($policy->sendMessage($outsider, $conversation))->toBeFalse();
});
