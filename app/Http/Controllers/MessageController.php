<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use App\Notifications\NewMessageNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MessageController extends Controller
{
    public function store(StoreMessageRequest $request, Conversation $conversation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->safe()->only(['body', 'attachment']);
        $attachmentPath = null;

        if (isset($validated['attachment'])) {
            $storedPath = $validated['attachment']->store(
                Message::ATTACHMENT_PATH_PREFIX.$conversation->id.'/'.$user->id,
                'local'
            );

            abort_if($storedPath === false, 500, __('The image could not be saved.'));

            $attachmentPath = $storedPath;
        }

        try {
            $message = DB::transaction(function () use ($conversation, $user, $validated, $attachmentPath): Message {
                $message = $conversation->messages()->create([
                    'sender_id' => $user->id,
                    'body' => $validated['body'] ?? null,
                    'attachment_path' => $attachmentPath,
                    'read_at' => now(),
                ]);

                $conversation->forceFill([
                    'last_message_at' => $message->created_at ?? now(),
                ])->save();

                return $message;
            });
        } catch (Throwable $exception) {
            if ($attachmentPath !== null) {
                Storage::disk('local')->delete($attachmentPath);
            }

            throw $exception;
        }

        $this->notifyRecipient($conversation, $message, $user);

        return redirect()->route('conversations.show', $conversation)
            ->with('status', __('Message sent.'));
    }

    private function notifyRecipient(Conversation $conversation, Message $message, User $sender): void
    {
        $recipient = $conversation->otherParticipant($sender);

        if ($recipient === null || ! MarketplaceNotification::databaseTableExists()) {
            return;
        }

        $notification = new NewMessageNotification($conversation, $sender);

        $alreadyNotified = $recipient->unreadNotifications()
            ->where('data->key', $notification->translationKey)
            ->where('data->params->conversation', $conversation->id)
            ->exists();

        if (! $alreadyNotified) {
            $recipient->notify($notification);
        }
    }
}
