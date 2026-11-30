@extends('layouts.marketplace')

@section('title', __('Review :name', ['name' => $seller->name]).' - '.config('app.name'))

@section('content')
    @php
        $ratingLabels = [
            1 => __('1 star'),
            2 => __('2 stars'),
            3 => __('3 stars'),
            4 => __('4 stars'),
            5 => __('5 stars'),
        ];
        $selectedRating = (int) old('rating', $review->rating);
    @endphp

    <x-page-heading
        :title="__('Review :name', ['name' => $seller->name])"
        :description="__('Share your experience with this seller.')"
    />

    <p class="mb-6 text-sm text-forest-700 dark:text-mint-100/80">
        {{ __('Order :number', ['number' => $order->order_number]) }} &middot; {{ $orderItem->product_title }}
    </p>

    <x-alert class="mb-6">{{ __('Only buyers who completed this order can review this seller.') }}</x-alert>

    @if ($errors->any())
        <x-alert type="error" class="mb-6">{{ $errors->first() }}</x-alert>
    @endif

    <form method="POST" action="{{ route('reviews.update', $review) }}" class="grid gap-6 rounded-[1.75rem] border border-white/70 bg-white/65 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
        @csrf
        @method('PUT')

        <fieldset>
            <legend class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Rating') }}</legend>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($ratingLabels as $value => $label)
                    <label for="rating-{{ $value }}" class="flex cursor-pointer items-center gap-2 rounded-full border border-sage-200 bg-white/80 px-3 py-2 text-sm font-medium text-forest-800 transition hover:bg-white focus-within:border-forest-600 dark:border-white/15 dark:bg-white/5 dark:text-mint-100 dark:focus-within:border-mint-300">
                        <input
                            id="rating-{{ $value }}"
                            type="radio"
                            name="rating"
                            value="{{ $value }}"
                            @checked($selectedRating === $value)
                            required
                            class="size-4 accent-forest-700 focus-ring dark:accent-mint-300"
                        >
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            @error('rating')
                <p class="mt-2 text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
            @enderror
        </fieldset>

        <div class="space-y-2">
            <label for="body" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Your review') }}</label>
            <textarea id="body" name="body" rows="5" maxlength="1000" class="block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">{{ old('body', $review->body) }}</textarea>
            @error('body')
                <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-wrap gap-3 border-t border-sage-200 pt-6 dark:border-white/10">
            <x-gradient-button type="submit">{{ __('Save review') }}</x-gradient-button>
            <x-button as="a" href="{{ route('orders.show', $order) }}" variant="secondary">{{ __('Cancel') }}</x-button>
        </div>
    </form>
@endsection
