<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreConversationRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ConversationController extends Controller
{
    public function store(StoreConversationRequest $request, Product $product): RedirectResponse
    {
        $buyer = $request->user();

        abort_if($buyer === null || $product === null, 403);

        $attributes = [
            'buyer_id' => $buyer->id,
            'seller_id' => $product->seller_id,
            'product_id' => $product->id,
        ];

        try {
            $conversation = Conversation::query()->firstOrCreate($attributes);
        } catch (QueryException $exception) {
            $conversation = Conversation::query()->where($attributes)->first();

            if ($conversation === null) {
                throw $exception;
            }
        }

        $order = $request->linkedOrder();

        if ($order !== null && $conversation->order_id === null) {
            $conversation->forceFill(['order_id' => $order->id])->save();
        }

        return redirect()->route('conversations.show', $conversation)
            ->with('status', __('Conversation started.'));
    }

    public function index(Request $request): View
    {
        if (! Schema::hasTable('conversations') || ! Schema::hasTable('messages')) {
            return view('conversations.index', [
                'conversations' => new LengthAwarePaginator([], 0, 15, 1, ['path' => $request->url()]),
            ]);
        }

        /** @var User $user */
        $user = $request->user();

        $conversations = Conversation::query()
            ->forParticipant($user)
            ->with([
                'buyer',
                'seller',
                'product.images' => fn (HasMany $query) => $query->orderBy('sort_order'),
                'latestMessage.sender',
            ])
            ->withCount([
                'messages as unread_messages_count' => fn (Builder $query): Builder => $query
                    ->where('sender_id', '!=', $user->id)
                    ->whereNull('read_at'),
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(15);

        return view('conversations.index', ['conversations' => $conversations]);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('view', $conversation), 404);

        $conversation->markMessagesReadFor($user);
        $conversation->loadMissing(['buyer', 'seller', 'product']);

        $messages = $conversation->messages()
            ->with('sender')
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $chronologicalMessages = $messages->getCollection()
            ->sortBy(fn (Message $message): string => ($message->created_at?->toIso8601String() ?? '').'-'.$message->id)
            ->values();

        $messages->setCollection($chronologicalMessages);

        $product = $conversation->product;

        return view('conversations.show', [
            'conversation' => $conversation,
            'messages' => $messages,
            'otherParticipant' => $conversation->otherParticipant($user),
            'productAvailable' => $product !== null
                && Product::query()->availableForPurchase()->whereKey($product->id)->exists(),
        ]);
    }
}
