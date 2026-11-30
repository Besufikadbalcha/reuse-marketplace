<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MessageImageController extends Controller
{
    public function show(Request $request, Conversation $conversation, Message $message): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('view', $conversation), 404);
        abort_unless($message->conversation_id === $conversation->id && $message->hasAttachment(), 404);
        abort_unless($message->isPrivateImagePath((int) $conversation->id, (int) $message->sender_id), 404);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($message->attachment_path), 404);

        $response = response()->file($disk->path($message->attachment_path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }
}
