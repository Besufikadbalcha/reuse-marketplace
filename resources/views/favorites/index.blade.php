@extends('layouts.marketplace')

@section('title', __('Favorites').' - '.config('app.name'))

@section('content')
    <x-page-heading
        :eyebrow="__('My Account')"
        :title="__('Favorites')"
        :description="__('Items you saved for later. Only you can see this list.')"
    />

    <x-account-tabs active="favorites" />

    @if (session('status'))
        <x-alert class="mb-6">{{ __(session('status')) }}</x-alert>
    @endif

    @if ($favorites->isEmpty())
        <x-alert type="warning" class="text-center">
            <div class="mx-auto flex max-w-xl flex-col items-center gap-3">
                <h2 class="text-2xl font-semibold">{{ __('No favorites yet') }}</h2>
                <p class="text-base text-forest-700 dark:text-mint-100/80">{{ __('Save items you like with the heart button, then find them here.') }}</p>
                <x-button as="a" href="{{ route('home') }}">{{ __('Browse listings') }}</x-button>
            </div>
        </x-alert>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($favorites->pluck('product') as $product)
                @include('products.partials.card', [
                    'product' => $product,
                    'favoriteProductIds' => $favoriteProductIds,
                    'showFavoriteButton' => true,
                    'trustBadgesBySellerId' => $trustBadgesBySellerId ?? [],
                ])
            @endforeach
        </div>

        <div class="mt-6 rounded-[1.5rem] border border-white/70 bg-white/60 p-4 shadow-soft backdrop-blur-xl dark:border-white/10 dark:bg-forest-950/60 sm:p-5">
            {{ $favorites->links() }}
        </div>
    @endif
@endsection
