@extends('layouts.marketplace')

@section('title', $product->title.' - '.config('app.name'))

@section('content')
    @php($isFavorite = $isFavorite ?? false)

    <div class="mb-6">
        <x-button as="a" href="{{ route('home') }}" variant="ghost" class="-ml-3">
            <span aria-hidden="true">&larr;</span>
            {{ __('Back to marketplace') }}
        </x-button>
    </div>

    <div class="grid min-w-0 gap-8 lg:grid-cols-2">
        <section aria-label="{{ __('Product images') }}" class="brand-panel min-w-0 overflow-hidden border border-white/70 bg-white/60 p-4 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-6">
            @if ($product->images->isNotEmpty())
                <div data-product-gallery class="space-y-4">
                    <div class="overflow-hidden rounded-2xl border border-white/70 bg-sage-100 dark:border-white/10 dark:bg-forest-900">
                        <img
                            src="{{ $product->images->first()->url() }}"
                            alt="{{ __('Photo :number of :title', ['number' => 1, 'title' => $product->title]) }}"
                            data-product-gallery-main
                            class="aspect-[4/3] w-full object-contain"
                        >
                    </div>

                    @if ($product->images->count() > 1)
                        <div class="grid grid-cols-4 gap-3 sm:grid-cols-5" aria-label="{{ __('Product image thumbnails') }}">
                            @foreach ($product->images as $image)
                                <button
                                    type="button"
                                    data-product-gallery-thumb
                                    data-image-url="{{ $image->url() }}"
                                    data-image-alt="{{ __('Photo :number of :title', ['number' => $loop->iteration, 'title' => $product->title]) }}"
                                    class="overflow-hidden rounded-xl border-2 {{ $loop->first ? 'border-forest-500 dark:border-mint-300' : 'border-transparent' }} bg-sage-100 focus-ring dark:bg-forest-900"
                                    aria-label="{{ __('View image :number', ['number' => $loop->iteration]) }}"
                                >
                                    <img src="{{ $image->url() }}" alt="" loading="lazy" class="aspect-square w-full object-cover">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @else
                <div class="flex aspect-[4/3] items-center justify-center rounded-2xl border border-dashed border-sage-300 bg-sage-50 text-sm text-forest-700 dark:border-forest-700 dark:bg-forest-900/50 dark:text-mint-100/70">
                    {{ __('No image available') }}
                </div>
            @endif
        </section>

        <section aria-label="{{ __('Product details') }}" class="brand-panel min-w-0 border border-white/70 bg-white/70 p-6 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <x-badge tone="mint">{{ __($product->conditionLabel()) }}</x-badge>
                <a href="{{ route('categories.show', $product->category) }}" class="rounded-full bg-cream-100/80 px-3 py-1 font-medium text-forest-800 hover:bg-cream-200 focus-ring dark:bg-forest-900/70 dark:text-mint-100 dark:hover:bg-forest-800">
                    {{ $product->category->name }}
                </a>
                @if ($product->location)
                    <span class="rounded-full bg-sage-100/80 px-3 py-1 font-medium text-forest-800 dark:bg-forest-900/70 dark:text-mint-100">{{ $product->location->name }}</span>
                @endif
            </div>

            <h1 class="mt-5 text-4xl font-semibold tracking-tight text-forest-900 dark:text-white sm:text-5xl">{{ $product->title }}</h1>

            <p class="mt-4 text-xl font-semibold text-forest-800 dark:text-mint-200">{{ $product->formattedPrice() }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <p class="text-sm text-forest-600 dark:text-mint-100/70">{{ __('Listed: :date', ['date' => \App\Models\Product::formatDate($product->created_at)]) }}</p>

                @auth
                    @unless ($isOwnProduct)
                        <form method="POST" action="{{ $isFavorite ? route('products.unfavorite', $product) : route('products.favorite', $product) }}">
                            @csrf
                            @if ($isFavorite)
                                @method('DELETE')
                            @endif
                            <button
                                type="submit"
                                aria-label="{{ $isFavorite ? __('Remove :title from favorites', ['title' => $product->title]) : __('Add :title to favorites', ['title' => $product->title]) }}"
                                class="grid size-8 place-items-center rounded-full border border-sage-200 bg-white/80 text-forest-700 transition hover:bg-white focus-ring dark:border-white/15 dark:bg-forest-900/60 dark:text-mint-100 dark:hover:bg-forest-800"
                            >
                                <x-info-icon name="heart" class="size-4 {{ $isFavorite ? 'fill-current text-blush-600 dark:text-blush-300' : '' }}" />
                            </button>
                        </form>
                    @endunless
                @endauth
            </div>

            <div class="mt-7 space-y-6 border-t border-sage-200 pt-6 dark:border-white/10">
                <div>
                    <h2 class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Description') }}</h2>
                    <p class="mt-2 whitespace-pre-line text-base leading-relaxed text-forest-800 dark:text-mint-100/85">{{ $product->description }}</p>
                    <p class="mt-3 flex items-start gap-2 rounded-xl bg-sage-50/80 px-3 py-2 text-xs text-forest-700 dark:bg-forest-900/50 dark:text-mint-100/75">
                        <x-info-icon name="shield" class="mt-0.5 size-4 shrink-0" />
                        <span>{{ __('Check the description and photos carefully, and ask the seller about any defects before buying.') }}</span>
                    </p>
                </div>

                <div>
                    <h2 class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Seller') }}</h2>
                    <p class="mt-2 text-base font-medium text-forest-900 dark:text-white">
                        <a href="{{ route('sellers.show', $product->seller) }}" class="rounded-sm hover:underline focus-ring">{{ $product->seller->name }}</a>
                    </p>
                    <p class="mt-1 text-sm text-forest-700 dark:text-mint-100/80">{{ __('Member since :date', ['date' => \App\Models\Product::formatDate($product->seller->created_at)]) }}</p>
                    @if (($sellerTrustBadges ?? []) !== [])
                        <div class="mt-3 flex flex-wrap gap-2">
                            <x-seller-trust-badges :badges="$sellerTrustBadges" />
                        </div>
                    @endif
                </div>

                <div class="border-t border-sage-200 pt-6 dark:border-white/10">
                    @if ($isOwnProduct)
                        <div class="flex flex-wrap items-center gap-3">
                            <x-button as="a" href="{{ route('seller.products.edit', $product) }}">{{ __('Edit listing') }}</x-button>
                            <form method="POST" action="{{ route('seller.products.destroy', $product) }}" onsubmit="return confirm('{{ __('Archive this listing?') }}')">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" variant="ghost">{{ __('Archive listing') }}</x-button>
                            </form>
                        </div>
                    @elseif (($canCheckoutOffer ?? false) && ($activeOffer ?? null) !== null)
                        <div class="grid gap-3">
                            <div class="flex flex-wrap items-center gap-3">
                                <x-badge tone="mint">{{ __('Offer accepted') }}</x-badge>
                                <p class="text-sm text-forest-700 dark:text-mint-100/80">{{ __('Your agreed price is reserved for 30 minutes.') }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <x-button as="a" href="{{ route('checkout.create', [$product, 'offer_id' => $activeOffer->id]) }}">{{ __('Complete offer checkout') }}</x-button>
                                <x-button as="a" href="{{ route('offers.show', $activeOffer) }}" variant="secondary">{{ __('View offer') }}</x-button>
                            </div>
                        </div>
                    @elseif ($canPurchase)
                        @auth
                            <div class="flex flex-wrap items-center gap-3">
                                <x-button as="a" href="{{ route('checkout.create', $product) }}">{{ __('Buy now') }}</x-button>
                                @if (($canOffer ?? false))
                                    <x-button as="a" href="{{ route('offers.create', $product) }}" variant="secondary">{{ __('Make an offer') }}</x-button>
                                @endif
                                @if (($activeOffer ?? null) !== null)
                                    <x-button as="a" href="{{ route('offers.show', $activeOffer) }}" variant="secondary">{{ __('View offer') }}</x-button>
                                @endif
                            </div>
                        @else
                            <p class="text-base text-forest-700 dark:text-mint-100/80">{{ __('Log in to buy this item.') }}</p>
                            <x-button as="a" href="{{ route('checkout.create', $product) }}" variant="secondary" class="mt-4">{{ __('Log in to buy now') }}</x-button>
                        @endauth
                    @else
                        <div class="flex flex-wrap items-center gap-3">
                            <x-badge tone="blush">{{ __('Unavailable') }}</x-badge>
                            <p class="text-base font-medium text-forest-700 dark:text-mint-100/80">{{ __('This item is no longer available.') }}</p>
                        </div>
                    @endif

                    @if (($canMessageSeller ?? false))
                        <form method="POST" action="{{ route('conversations.store', $product) }}" class="mt-4">
                            @csrf
                            @if (($messageSellerOrder ?? null) !== null)
                                <input type="hidden" name="order_id" value="{{ $messageSellerOrder->id }}">
                            @endif
                            <x-button type="submit" variant="secondary">
                                {{ __('Message seller') }}
                            </x-button>
                        </form>
                    @endif

                    @auth
                        @unless ($isOwnProduct)
                            <x-button as="a" href="{{ route('reports.products.create', $product) }}" variant="ghost" compact class="-ml-3 mt-3">
                                <x-info-icon name="flag" class="size-4" />
                                {{ __('Report listing') }}
                            </x-button>
                        @endunless
                    @endauth
                </div>
            </div>
        </section>
    </div>

    @if ($similarProducts->isNotEmpty())
        <section class="mt-12" aria-labelledby="similar-adverts-heading">
            <h2 id="similar-adverts-heading" class="text-2xl font-semibold tracking-tight text-forest-900 dark:text-white">{{ __('Similar adverts') }}</h2>
            <div class="mt-5 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($similarProducts as $similarProduct)
                    @include('products.partials.card', [
                        'product' => $similarProduct,
                        'favoriteProductIds' => $favoriteProductIds ?? collect(),
                        'trustBadgesBySellerId' => $trustBadgesBySellerId ?? [],
                    ])
                @endforeach
            </div>
        </section>
    @endif

    @if (filled($recentlyViewed ?? null))
        <section class="mt-12" aria-labelledby="recently-viewed-heading">
            <h2 id="recently-viewed-heading" class="text-2xl font-semibold tracking-tight text-forest-900 dark:text-white">{{ __('Recently viewed') }}</h2>
            <div class="mt-5 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($recentlyViewed as $recentProduct)
                    @include('products.partials.card', [
                        'product' => $recentProduct,
                        'favoriteProductIds' => $favoriteProductIds ?? collect(),
                        'trustBadgesBySellerId' => $trustBadgesBySellerId ?? [],
                        'showFavoriteButton' => true,
                    ])
                @endforeach
            </div>
        </section>
    @endif

    <script>
        document.querySelectorAll('[data-product-gallery]').forEach((gallery) => {
            const main = gallery.querySelector('[data-product-gallery-main]');
            const thumbs = Array.from(gallery.querySelectorAll('[data-product-gallery-thumb]'));

            if (! main || thumbs.length === 0) {
                return;
            }

            thumbs.forEach((thumb) => {
                thumb.addEventListener('click', () => {
                    main.src = thumb.dataset.imageUrl;
                    main.alt = thumb.dataset.imageAlt || main.alt;
                    thumbs.forEach((item) => {
                        item.classList.remove('border-forest-500', 'dark:border-mint-300');
                        item.classList.add('border-transparent');
                    });
                    thumb.classList.add('border-forest-500', 'dark:border-mint-300');
                    thumb.classList.remove('border-transparent');
                });
            });
        });
    </script>
@endsection
