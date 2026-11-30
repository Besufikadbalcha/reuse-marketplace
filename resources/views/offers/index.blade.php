@extends('layouts.marketplace')

@section('title', __('Offers').' - '.config('app.name'))

@section('content')
    <x-account-tabs active="offers" />

    <x-page-heading
        :eyebrow="__('Price negotiation')"
        :title="__('Your offers')"
        :description="__('Track offers you sent and offers you received.')"
    />

    @if ($offers->isEmpty())
        <x-alert type="info" :title="__('No offers yet')">
            {{ __('When you make or receive an offer, it will appear here.') }}
        </x-alert>
    @else
        <div class="grid gap-4">
            @foreach ($offers as $offer)
                @php
                    $otherParty = (int) $offer->buyer_id === (int) auth()->id() ? $offer->seller : $offer->buyer;
                @endphp
                <article class="brand-panel flex flex-wrap items-center justify-between gap-4 border border-white/70 bg-white/70 p-5 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-lg font-semibold text-forest-900 dark:text-white">{{ $offer->product?->title ?? __('Listing unavailable') }}</h2>
                            <x-badge tone="mint">{{ $offer->statusLabel() }}</x-badge>
                        </div>
                        <p class="mt-1 text-sm text-forest-700 dark:text-mint-100/75">
                            {{ (int) $offer->buyer_id === (int) auth()->id() ? __('Sent to :name', ['name' => $otherParty?->name]) : __('Received from :name', ['name' => $otherParty?->name]) }}
                        </p>
                        <p class="mt-1 text-sm text-sage-700 dark:text-mint-100/70">{{ __('Offered :amount', ['amount' => $offer->formattedAmount()]) }}</p>
                    </div>
                    <x-button as="a" href="{{ route('offers.show', $offer) }}" variant="secondary">
                        {{ __('View offer') }}
                    </x-button>
                </article>
            @endforeach
        </div>

        <div class="mt-6">{{ $offers->links() }}</div>
    @endif
@endsection
