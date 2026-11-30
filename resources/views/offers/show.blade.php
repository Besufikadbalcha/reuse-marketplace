@extends('layouts.marketplace')

@section('title', __('Offer for :item', ['item' => $offer->product?->title ?? __('Listing')]).' - '.config('app.name'))

@section('content')
    <x-account-tabs active="offers" />

    <div class="mb-6">
        <x-button as="a" href="{{ route('offers.index') }}" variant="ghost" class="-ml-3">
            <span aria-hidden="true">&larr;</span>
            {{ __('Back to offers') }}
        </x-button>
    </div>

    <x-page-heading
        :eyebrow="__('Price negotiation')"
        :title="__('Offer for :item', ['item' => $offer->product?->title ?? __('Listing')])"
        :description="__('Review the offer and respond before it expires.')"
    />

    @if ($errors->any())
        <x-alert type="error" :title="__('Please check the details below.')" class="mb-6">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="grid content-start gap-6 rounded-[1.75rem] border border-white/70 bg-white/65 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
            <div class="flex flex-wrap items-center gap-2">
                <x-badge tone="mint">{{ $offer->statusLabel() }}</x-badge>
                <p class="text-sm text-sage-700 dark:text-mint-100/70">{{ __('Expires :date', ['date' => \App\Models\Product::formatDate($offer->expires_at)]) }}</p>
            </div>

            <div class="rounded-2xl border border-white/70 bg-cream-50/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                <p class="text-sm text-sage-700 dark:text-mint-100/70">{{ __('Offered amount') }}</p>
                <p class="mt-1 text-3xl font-semibold text-forest-900 dark:text-white">{{ $offer->formattedAmount() }}</p>
                @if ($offer->product)
                    <p class="mt-2 text-sm text-sage-700 dark:text-mint-100/70">{{ __('Listed price') }}: {{ $offer->product->formattedPrice() }}</p>
                @endif
            </div>

            <div class="grid gap-2 text-sm">
                <p><span class="font-semibold text-forest-900 dark:text-white">{{ __('From') }}:</span> {{ $offer->author?->name }}</p>
                <p><span class="font-semibold text-forest-900 dark:text-white">{{ __('To') }}:</span> {{ $offer->recipient?->name }}</p>
                @if (filled($offer->message))
                    <p class="mt-2 whitespace-pre-line rounded-2xl bg-sage-50/80 p-4 text-forest-800 dark:bg-forest-900/50 dark:text-mint-100/85">{{ $offer->message }}</p>
                @endif
            </div>

            @if ($offer->status === \App\Models\Offer::STATUS_ACCEPTED && $offer->accepted_order_id !== null)
                <x-alert type="info" :title="__('This offer has an order.')">
                    <x-button as="a" href="{{ route('orders.show', $offer->acceptedOrder) }}" variant="secondary">{{ __('View order') }}</x-button>
                </x-alert>
            @endif

            @if ($canCheckout && $offer->product)
                <x-alert type="info" :title="__('This offer was accepted.')">
                    <p>{{ __('Complete checkout within 30 minutes to keep the agreed price.') }}</p>
                    <x-button as="a" href="{{ route('checkout.create', [$offer->product, 'offer_id' => $offer->id]) }}" class="mt-3">
                        {{ __('Complete checkout') }}
                    </x-button>
                </x-alert>
            @endif

            @if ($canAccept || $canReject || $canWithdraw)
                <div class="flex flex-wrap gap-3 border-t border-sage-200 pt-6 dark:border-white/10">
                    @if ($canAccept)
                        <form method="POST" action="{{ route('offers.accept', $offer) }}">
                            @csrf
                            <x-gradient-button type="submit">{{ __('Accept offer') }}</x-gradient-button>
                        </form>
                    @endif

                    @if ($canReject)
                        <form method="POST" action="{{ route('offers.reject', $offer) }}">
                            @csrf
                            <x-button type="submit" variant="secondary">{{ __('Reject offer') }}</x-button>
                        </form>
                    @endif

                    @if ($canWithdraw)
                        <form method="POST" action="{{ route('offers.withdraw', $offer) }}">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" variant="ghost">{{ __('Withdraw offer') }}</x-button>
                        </form>
                    @endif
                </div>
            @endif
        </section>

        @if ($canCounter)
            <aside class="grid content-start gap-5 rounded-[1.75rem] border border-white/70 bg-white/60 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-7">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Counter offer') }}</p>
                    <p class="mt-2 text-sm text-sage-700 dark:text-mint-100/70">{{ __('Send a different price back to the other party.') }}</p>
                </div>

                <form method="POST" action="{{ route('offers.counter', $offer) }}" class="grid gap-4">
                    @csrf
                    <x-field name="amount" :label="__('Counter amount (ETB)')" type="number" min="0.01" max="1000000" step="0.01" :value="old('amount')" />
                    <div class="space-y-2">
                        <label for="counter_message" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Message (optional)') }}</label>
                        <textarea id="counter_message" name="message" rows="4" maxlength="1000" class="block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-sm text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">{{ old('message') }}</textarea>
                        @error('message')
                            <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>
                    <x-button type="submit">{{ __('Send counter offer') }}</x-button>
                </form>
            </aside>
        @endif
    </div>
@endsection
