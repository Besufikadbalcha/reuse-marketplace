@extends('layouts.marketplace')

@section('title', __('Make an offer').' - '.config('app.name'))

@section('content')
    <x-account-tabs active="offers" />

    <div class="mb-6">
        <x-button as="a" href="{{ route('products.show', $product->slug) }}" variant="ghost" class="-ml-3">
            <span aria-hidden="true">&larr;</span>
            {{ __('Back to listing') }}
        </x-button>
    </div>

    <x-page-heading
        :eyebrow="__('Price negotiation')"
        :title="__('Make an offer')"
        :description="__('Suggest a price for this item. The seller can accept, reject, or send a counter offer.')"
    />

    @if ($errors->any())
        <x-alert type="error" :title="__('Please check your offer.')" class="mb-6">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <form method="POST" action="{{ route('offers.store', $product) }}" class="grid content-start gap-6 rounded-[1.75rem] border border-white/70 bg-white/65 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
            @csrf

            <section class="grid gap-4">
                <h2 class="text-sm font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Your offer') }}</h2>
                <x-field name="amount" :label="__('Offer amount (ETB)')" type="number" min="0.01" max="1000000" step="0.01" :value="old('amount')" />
                <div class="space-y-2">
                    <label for="message" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Message (optional)') }}</label>
                    <textarea id="message" name="message" rows="4" maxlength="1000" class="block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-sm text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">{{ old('message') }}</textarea>
                    @error('message')
                        <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            <section class="grid gap-2 rounded-2xl border border-mint-200/80 bg-mint-50/70 p-4 text-sm text-forest-800 dark:border-white/10 dark:bg-forest-900/50 dark:text-mint-100/90">
                <p class="font-semibold">{{ __('How negotiation works') }}</p>
                <p>{{ __('Your offer stays open for seven days. If the seller accepts, you will have 30 minutes to complete checkout at the agreed price.') }}</p>
            </section>

            <x-gradient-button type="submit">{{ __('Send offer') }}</x-gradient-button>
        </form>

        <aside class="grid content-start gap-4 rounded-[1.75rem] border border-white/70 bg-white/60 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-7">
            <p class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Listing') }}</p>
            @if ($product->images->isNotEmpty())
                <img src="{{ $product->images->first()->url() }}" alt="{{ $product->title }}" class="aspect-[4/3] w-full rounded-2xl object-cover">
            @endif
            <div>
                <p class="font-semibold text-forest-900 dark:text-white">{{ $product->title }}</p>
                <p class="mt-1 text-sm text-sage-700 dark:text-mint-100/70">{{ __('Listed price') }}</p>
                <p class="text-lg font-semibold text-forest-900 dark:text-white">{{ $product->formattedPrice() }}</p>
            </div>
        </aside>
    </div>
@endsection
