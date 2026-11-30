<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\User;

final class NewMessageNotification extends MarketplaceNotification
{
    public function __construct(Conversation $conversation, User $sender)
    {
        parent::__construct(
            type: 'new_message',
            translationKey: 'New message from :sender',
            params: ['sender' => $sender->name, 'conversation' => $conversation->id],
            url: route('conversations.show', $conversation),
        );
    }
}
