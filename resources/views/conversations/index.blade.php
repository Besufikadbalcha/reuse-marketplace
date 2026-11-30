@extends('layouts.marketplace')

@section('title', __('Messages').' - '.config('app.name'))

@section('content')
    <section class="relative mb-8 overflow-hidden rounded-[1.75rem] border border-mint-200/80 bg-mint-50/85 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
        <div class="pointer-events-none absolute -right-16 -top-20 size-64 rounded-full bg-mint-200/60 blur-3xl dark:bg-mint-300/10" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-24 left-1/3 size-72 rounded-full bg-beige-200/60 blur-3xl dark:bg-beige-900/20" aria-hidden="true"></div>

        <div class="relative flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between [&>div:first-child]:mb-0">
            <x-page-heading
                :eyebrow="__('Your conversations')"
                :title="__('Messages')"
                :description="__('Conversations with buyers and sellers about listings.')"
            />
            <x-button as="a" href="{{ route('home') }}" variant="secondary" class="self-start sm:self-auto">
                {{ __('Browse products') }}
            </x-button>
        </div>
    </section>

    <x-account-tabs active="messages" />

    @if (session('status'))
        <x-alert class="mb-6">{{ __(session('status')) }}</x-alert>
    @endif

    @if ($conversations->isEmpty())
        <div class="grid justify-items-center gap-4 rounded-[1.75rem] border border-white/70 bg-white/65 px-6 py-14 text-center shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
            <x-alert type="warning">{{ __('No conversations yet. Message a seller from any listing to start one.') }}</x-alert>
            <x-button as="a" href="{{ route('home') }}" variant="secondary">{{ __('Browse products') }}</x-button>
        </div>
    @else
        <div class="grid gap-4">
            @foreach ($conversations as $conversation)
                @php
                    $otherParticipant = $conversation->otherParticipant(auth()->user());
                    $latestMessage = $conversation->latestMessage;
                    $preview = $latestMessage === null
                        ? __('No messages yet')
                        : ($latestMessage->hasAttachment()
                            ? __('Image')
                            : $latestMessage->body);
                @endphp

                <a
                    href="{{ route('conversations.show', $conversation) }}"
                    class="flex flex-wrap items-center gap-4 rounded-[1.5rem] border border-white/70 bg-white/65 p-5 shadow-soft backdrop-blur-2xl transition hover:-translate-y-0.5 hover:bg-white/80 focus-ring dark:border-white/10 dark:bg-forest-950/70 dark:hover:bg-forest-900/70 sm:flex-nowrap"
                >
                    @if ($conversation->product?->images->isNotEmpty())
                        <img
                            src="{{ $conversation->product->images->first()->url() }}"
                            alt=""
                            loading="lazy"
                            class="size-16 shrink-0 rounded-2xl border border-white/70 object-cover dark:border-white/10"
                        >
                    @else
                        <span class="grid size-16 shrink-0 place-items-center rounded-2xl border border-dashed border-sage-300 bg-sage-50 text-xs text-forest-600 dark:border-forest-700 dark:bg-forest-900/50 dark:text-mint-100/70">
                            {{ __('No image available') }}
                        </span>
                    @endif

                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-forest-900 dark:text-white">{{ $otherParticipant?->name ?? __('Member') }}</span>
                            @if (($conversation->unread_messages_count ?? 0) > 0)
                                <span data-unread-messages-count="{{ $conversation->unread_messages_count }}" class="rounded-full bg-forest-800 px-2.5 py-0.5 text-xs font-semibold text-white dark:bg-mint-200 dark:text-forest-950">
                                    {{ $conversation->unread_messages_count }} {{ __('Unread') }}
                                </span>
                            @endif
                        </span>

                        @if ($conversation->product)
                            <span class="mt-1 block truncate text-sm font-medium text-forest-700 dark:text-mint-100/80">{{ $conversation->product->title }}</span>
                        @endif

                        <span class="mt-2 block truncate text-sm text-sage-700 dark:text-mint-100/70">{{ $preview }}</span>
                        <span class="mt-1 block text-xs text-sage-600 dark:text-mint-100/60">{{ $conversation->last_message_at?->diffForHumans() ?? $conversation->created_at?->diffForHumans() }}</span>
                    </span>

                    <span class="shrink-0 text-sm font-semibold text-forest-700 dark:text-mint-200">{{ __('Open') }} &rarr;</span>
                </a>
            @endforeach
        </div>

        <div class="mt-8 flex justify-center">
            {{ $conversations->links() }}
        </div>
    @endif
@endsection
