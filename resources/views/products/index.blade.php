@extends('layouts.marketplace')

@section('title', ($isLandingPage ? __('homepage.hero.heading') : __('Browse products')).' - '.config('app.name'))

@if ($isLandingPage)
    @section('meta-description', __('homepage.meta_description'))
@else
    @section('meta-description', __('Explore approved second-hand listings from sellers across :app.', ['app' => config('app.name')]))
@endif

@section('content')
    @php
        $categoryIcons = [
            'bicycles' => 'bike',
            'mobile-phones' => 'phone',
            'furniture' => 'sofa',
            'books' => 'book',
            'clothing' => 'shirt',
        ];
        $heroCarouselItems = $heroShowcaseItems;
        $resultCountAnnouncement = __('Showing :first to :last of :total items', [
            'first' => $products->isEmpty() ? 0 : $products->firstItem(),
            'last' => $products->isEmpty() ? 0 : $products->lastItem(),
            'total' => $products->total(),
        ]);
        $heroShowcaseHasMultipleAds = count($heroCarouselItems) > 1;
        $heroShowcaseAdStepRem = 16 + 0.5;
        $heroShowcaseBoardMaxWidthRem = 96 - 4;
        $heroShowcaseTickerItems = $heroCarouselItems;
        $heroShowcaseSequenceWidthRem = 0;
        $heroShowcaseTickerDuration = 0;

        if ($heroShowcaseHasMultipleAds) {
            $heroShowcaseBaseWidthRem = count($heroCarouselItems) * $heroShowcaseAdStepRem;
            $heroShowcaseSequenceCopies = (int) ceil($heroShowcaseBoardMaxWidthRem / $heroShowcaseBaseWidthRem);
            $heroShowcaseTickerItems = [];

            for ($copy = 0; $copy < $heroShowcaseSequenceCopies; $copy++) {
                foreach ($heroCarouselItems as $heroShowcaseItem) {
                    $heroShowcaseTickerItems[] = $heroShowcaseItem;
                }
            }

            $heroShowcaseSequenceWidthRem = $heroShowcaseSequenceCopies * $heroShowcaseBaseWidthRem;
            $heroShowcaseTickerDuration = max(35, (int) round($heroShowcaseSequenceWidthRem / 2));
        }
    @endphp

    <p class="sr-only" role="status" data-results-announcement data-message="{{ $resultCountAnnouncement }}"></p>
    <script>
        (() => {
            const announcement = document.querySelector('[data-results-announcement]');

            if (! announcement) {
                return;
            }

            const message = announcement.dataset.message ?? '';

            announcement.textContent = '';
            window.setTimeout(() => {
                announcement.textContent = message;
            }, 0);
        })();
    </script>

    @if ($isLandingPage)
        <section class="flex flex-wrap items-end justify-between gap-2" aria-labelledby="home-hero-heading">
            <div class="min-w-0">
                <h1 id="home-hero-heading" class="text-2xl font-semibold tracking-tight text-forest-950 dark:text-white sm:text-3xl">
                    {{ __('homepage.hero.heading') }}
                </h1>
                <p class="mt-1 text-sm text-forest-700 dark:text-mint-100/75">
                    {{ __('homepage.hero.description') }}
                </p>
            </div>
        </section>

        <section class="mt-2" aria-label="{{ __('Featured promotions') }}">
            <div class="mb-1 flex items-center justify-between gap-2">
                <span class="inline-flex items-center gap-1.5 text-xs font-semibold uppercase leading-none tracking-widest text-forest-600 dark:text-mint-300">
                    <x-info-icon name="bag" class="size-3.5" />
                    {{ __('Featured Promotion') }}
                </span>
            </div>

            <div class="mx-auto w-full" data-hero-showcase-carousel role="group" aria-roledescription="{{ $heroShowcaseHasMultipleAds ? 'ticker' : 'group' }}" aria-label="{{ __('Featured promotions') }}">
                <div class="relative h-60 touch-pan-y select-none overflow-hidden rounded-3xl bg-sage-100 dark:bg-forest-900 sm:h-64 lg:h-64" data-hero-showcase-board>
                    @if ($heroCarouselItems === [])
                        <div class="flex h-full w-full items-center justify-center px-4 text-center">
                            <div class="grid max-w-md gap-3">
                                <span class="mx-auto grid size-11 place-items-center rounded-2xl bg-white/80 text-forest-700 shadow-sm dark:bg-forest-800/70 dark:text-mint-200">
                                    <x-info-icon name="bag" class="size-5" />
                                </span>
                                <div class="grid gap-1">
                                    <p class="text-base font-semibold text-forest-900 dark:text-white">{{ __('No featured promotions yet') }}</p>
                                    <p class="text-sm text-forest-700 dark:text-mint-100/75">
                                        {{ __('Promote an approved listing to show buyers what you are selling right here.') }}
                                    </p>
                                </div>
                                <div>
                                    <x-button as="a" href="{{ route('seller.promotions.index') }}" variant="secondary" compact>
                                        {{ __('Promote a listing') }}
                                    </x-button>
                                </div>
                            </div>
                        </div>
                    @else
                        <div
                            data-hero-showcase-ticker
                            class="{{ $heroShowcaseHasMultipleAds ? 'hero-promotion-ticker__track flex h-full w-max' : 'flex h-full w-full items-center justify-center' }}"
                            @if ($heroShowcaseHasMultipleAds) style="--hero-promotion-ticker-distance: -{{ $heroShowcaseSequenceWidthRem }}rem; animation-duration: {{ $heroShowcaseTickerDuration }}s" @endif
                        >
                            @foreach ($heroShowcaseHasMultipleAds ? [$heroShowcaseTickerItems, $heroShowcaseTickerItems] : [$heroShowcaseTickerItems] as $heroShowcaseSequence)
                                <div
                                    class="flex h-full w-max shrink-0 gap-2 pr-2"
                                    data-hero-showcase-ticker-sequence
                                    @if ($heroShowcaseHasMultipleAds && $loop->last) aria-hidden="true" @endif
                                >
                                    @foreach ($heroShowcaseSequence as $heroShowcaseAd)
                                        <a
                                            data-hero-showcase-ad
                                            data-hero-showcase-product-id="{{ $heroShowcaseAd['id'] }}"
                                            data-hero-showcase-images='@json($heroShowcaseAd["imageUrls"])'
                                            href="{{ $heroShowcaseAd['url'] }}"
                                            aria-label="{{ __('View :title', ['title' => $heroShowcaseAd['title']]) }}"
                                            @if ($heroShowcaseHasMultipleAds && $loop->parent->last) tabindex="-1" @endif
                                            class="relative block h-full w-64 shrink-0 overflow-hidden focus-ring"
                                            draggable="false"
                                        >
                                            <span class="relative flex h-full items-center justify-center overflow-hidden" data-hero-showcase-image-frame>
                                                <span class="hero-promotion-image-track flex h-full w-max items-center" data-hero-showcase-image-track>
                                                    @php($originalImageCount = count($heroShowcaseAd['imageUrls']))
                                                    @foreach (array_merge($heroShowcaseAd['imageUrls'], $originalImageCount > 1 ? $heroShowcaseAd['imageUrls'] : []) as $imageUrl)
                                                        @php($isPrimaryImage = $loop->first)
                                                        @php($isDuplicatedTrackImage = $originalImageCount > 1 && $loop->iteration > $originalImageCount)
                                                        <span class="flex h-full w-64 shrink-0 items-center justify-center px-2" @if ($isDuplicatedTrackImage) aria-hidden="true" @endif>
                                                            <img
                                                                src="{{ $imageUrl }}"
                                                                alt="{{ $isPrimaryImage ? $heroShowcaseAd['title'] : '' }}"
                                                                @if ($isPrimaryImage) data-hero-showcase-photo @endif
                                                                @if (! $isPrimaryImage) aria-hidden="true" @endif
                                                                class="max-h-full max-w-full object-contain"
                                                                draggable="false"
                                                                loading="lazy"
                                                            >
                                                        </span>
                                                    @endforeach
                                                </span>
                                            </span>
                                            <span class="absolute left-3 top-3 rounded-full bg-cream-100/90 px-2 py-0.5 text-[0.65rem] font-semibold uppercase tracking-widest text-forest-700 dark:bg-forest-900/80 dark:text-mint-200">
                                                {{ __('Sponsored') }}
                                            </span>
                                            <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-forest-950/90 via-forest-950/60 to-transparent px-3 pb-3 pt-8 text-white">
                                                <span class="block truncate text-base font-semibold">{{ $heroShowcaseAd['title'] }}</span>
                                                <span class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                                    <span class="font-semibold">{{ $heroShowcaseAd['price'] }}</span>
                                                    <span class="rounded-full bg-white/20 px-2 py-0.5 font-medium backdrop-blur">{{ $heroShowcaseAd['condition'] }}</span>
                                                </span>
                                            </span>
                                        </a>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                        <span data-hero-showcase-ticker-end aria-hidden="true" class="sr-only"></span>
                    @endif
                </div>
            </div>
        </section>

        @if ($isLandingPage && $heroCarouselItems !== [])
            <script>
                (() => {
                    const carousel = document.querySelector('[data-hero-showcase-carousel]');
                    const ticker = document.querySelector('[data-hero-showcase-ticker]');
                    const board = carousel?.querySelector('[data-hero-showcase-board]');
                    const firstSequence = carousel?.querySelector('[data-hero-showcase-ticker-sequence]');
                    const ads = carousel ? Array.from(carousel.querySelectorAll('[data-hero-showcase-ad]')) : [];
                    const isAnimatedTicker = ads.length > 1 && ticker?.classList.contains('hero-promotion-ticker__track') === true;
                    const tickerPixelsPerSecond = 32;
                    let measuredSequenceWidth = 0;
                    let isVisible = true;
                    let isHovered = false;
                    let isFocused = false;
                    let isDragging = false;
                    let didDrag = false;
                    let pointerId = null;
                    let startX = 0;
                    let startY = 0;
                    let lastX = 0;
                    let dragAxis = null;
                    let dragDistance = 0;
                    let manualOffset = 0;
                    let resumeTimer = null;

                    if (! carousel || ! ticker) {
                        return;
                    }

                    const tickerAnimation = () => ticker.getAnimations()[0] ?? null;

                    const imageTracks = Array.from(carousel.querySelectorAll('[data-hero-showcase-image-track]'));
                    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

                    imageTracks.forEach((track) => {
                        const images = JSON.parse(track.closest('[data-hero-showcase-ad]')?.dataset.heroShowcaseImages || '[]');
                        const count = Math.max(1, images.length);
                        track.style.setProperty('--hero-image-slide-duration', `${Math.max(8, count * 4)}s`);
                        if (count < 2) {
                            track.style.animation = 'none';
                            track.style.setProperty('transform', 'translateX(0)');
                        }
                    });

                    const syncTicker = () => {
                        const animation = tickerAnimation();
                        const shouldPause = ! isVisible || document.hidden || isHovered || isFocused || isDragging;
                        const shouldStopMotion = shouldPause || prefersReducedMotion.matches;

                        if (animation) {
                            if (shouldStopMotion) {
                                animation.pause();
                            } else {
                                animation.play();
                            }
                        }

                        imageTracks.forEach((track) => {
                            const images = JSON.parse(track.closest('[data-hero-showcase-ad]')?.dataset.heroShowcaseImages || '[]');

                            if (images.length < 2) {
                                return;
                            }

                            track.getAnimations().forEach((item) => {
                                if (shouldStopMotion) {
                                    item.pause();
                                } else {
                                    item.play();
                                }
                            });
                        });
                    };

                    const cancelResume = () => {
                        if (resumeTimer !== null) {
                            window.clearTimeout(resumeTimer);
                            resumeTimer = null;
                        }
                    };

                    const scheduleResume = () => {
                        cancelResume();

                        resumeTimer = window.setTimeout(() => {
                            resumeTimer = null;
                            syncTicker();
                        }, 700);
                    };

                    const parseDuration = (value) => {
                        if (typeof value === 'number') {
                            return value;
                        }

                        const match = String(value).trim().match(/^([\d.]+)(ms|s)?$/);

                        if (! match) {
                            return 60000;
                        }

                        return Number(match[1]) * (match[2] === 's' ? 1000 : 1);
                    };

                    const durationMs = () => {
                        const animation = tickerAnimation();
                        const timing = animation?.effect?.getComputedTiming();
                        const duration = parseDuration(timing?.duration ?? getComputedStyle(ticker).animationDuration);

                        return duration > 0 ? duration : 60000;
                    };

                    const sequenceWidth = () => measuredSequenceWidth || firstSequence?.getBoundingClientRect().width || ticker.scrollWidth / 2 || 1;

                    const applyTickerTiming = () => {
                        if (! isAnimatedTicker || ! firstSequence) {
                            return;
                        }

                        const renderedWidth = firstSequence.getBoundingClientRect().width;

                        if (renderedWidth <= 0) {
                            return;
                        }

                        const animation = tickerAnimation();
                        const previousDuration = durationMs();
                        const previousWidth = measuredSequenceWidth || renderedWidth;
                        const previousOffset = (Number(animation?.currentTime) || 0) / previousDuration * previousWidth;
                        const duration = Math.max(35000, Math.round(renderedWidth / tickerPixelsPerSecond * 1000));

                        ticker.style.setProperty('--hero-promotion-ticker-distance', `-${renderedWidth}px`);
                        ticker.style.animationDuration = `${duration}ms`;

                        if (animation) {
                            const offset = ((previousOffset % renderedWidth) + renderedWidth) % renderedWidth;

                            animation.currentTime = offset / renderedWidth * duration;
                        }

                        measuredSequenceWidth = renderedWidth;
                        syncTicker();
                    };

                    const adStepWidth = () => {
                        if (ads.length < 2) {
                            return sequenceWidth();
                        }

                        return Math.abs(ads[1].getBoundingClientRect().left - ads[0].getBoundingClientRect().left) || sequenceWidth();
                    };

                    const shiftBy = (distance) => {
                        const animation = tickerAnimation();
                        const width = sequenceWidth();

                        if (animation) {
                            const duration = durationMs();
                            const current = Number(animation.currentTime) || 0;
                            const next = ((current + (distance / width) * duration) % duration + duration) % duration;

                            animation.currentTime = next;
                            syncTicker();

                            return;
                        }

                        manualOffset -= distance;
                        ticker.style.transform = `translateX(${manualOffset}px)`;
                    };

                    const isHoverPointer = (event) => event.pointerType === 'mouse' || event.pointerType === 'pen';

                    board?.addEventListener('dragstart', (event) => event.preventDefault());

                    board?.addEventListener('pointerenter', (event) => {
                        if (! isHoverPointer(event)) {
                            return;
                        }

                        cancelResume();
                        isHovered = true;
                        syncTicker();
                    });

                    board?.addEventListener('pointerleave', (event) => {
                        if (! isHoverPointer(event)) {
                            return;
                        }

                        isHovered = false;
                        scheduleResume();
                    });

                    carousel.addEventListener('focusin', (event) => {
                        if (! event.target.matches?.(':focus-visible')) {
                            return;
                        }

                        cancelResume();
                        isFocused = true;
                        syncTicker();
                    });

                    carousel.addEventListener('focusout', (event) => {
                        if (carousel.contains(event.relatedTarget)) {
                            return;
                        }

                        isFocused = false;
                        scheduleResume();
                    });

                    const onPointerMove = (event) => {
                        if (! isDragging || event.pointerId !== pointerId) {
                            return;
                        }

                        const offsetX = event.clientX - startX;
                        const offsetY = event.clientY - startY;

                        if (! dragAxis && Math.hypot(offsetX, offsetY) > 6) {
                            dragAxis = Math.abs(offsetX) > Math.abs(offsetY) ? 'x' : 'y';

                            if (dragAxis === 'y') {
                                stopDragging(false);
                                scheduleResume();

                                return;
                            }
                        }

                        if (dragAxis !== 'x') {
                            return;
                        }

                        event.preventDefault();
                        didDrag = true;
                        dragDistance += lastX - event.clientX;
                        shiftBy(lastX - event.clientX);
                        lastX = event.clientX;
                    };

                    const stopDragging = (snap) => {
                        if (snap && didDrag) {
                            const step = adStepWidth();
                            const direction = dragDistance >= 0 ? 1 : -1;
                            const steps = Math.max(1, Math.round(Math.abs(dragDistance) / step));

                            shiftBy(direction * steps * step - dragDistance);
                        }

                        isDragging = false;
                        pointerId = null;
                        window.removeEventListener('pointermove', onPointerMove);
                        window.removeEventListener('pointerup', onPointerUp);
                        window.removeEventListener('pointercancel', onPointerCancel);

                        if (didDrag) {
                            window.setTimeout(() => {
                                didDrag = false;
                            }, 250);
                        }
                    };

                    const onPointerUp = (event) => {
                        if (! isDragging || event.pointerId !== pointerId) {
                            return;
                        }

                        stopDragging(true);
                        scheduleResume();
                    };

                    const onPointerCancel = (event) => {
                        if (! isDragging || event.pointerId !== pointerId) {
                            return;
                        }

                        stopDragging(false);
                        scheduleResume();
                    };

                    board?.addEventListener('pointerdown', (event) => {
                        if (! isAnimatedTicker || ! event.isPrimary || event.target.closest?.('button')) {
                            return;
                        }

                        if (event.pointerType === 'mouse' && event.button !== 0) {
                            return;
                        }

                        cancelResume();
                        isDragging = true;
                        didDrag = false;
                        dragAxis = null;
                        dragDistance = 0;
                        pointerId = event.pointerId;
                        startX = lastX = event.clientX;
                        startY = event.clientY;
                        window.addEventListener('pointermove', onPointerMove, { passive: false });
                        window.addEventListener('pointerup', onPointerUp);
                        window.addEventListener('pointercancel', onPointerCancel);
                        syncTicker();
                    });

                    carousel.addEventListener('click', (event) => {
                        const link = event.target.closest('a[data-hero-showcase-ad]');

                        if (! link) {
                            return;
                        }

                        if (didDrag) {
                            event.preventDefault();
                            event.stopPropagation();
                            didDrag = false;
                        }
                    }, true);

                    prefersReducedMotion.addEventListener?.('change', syncTicker);
                    document.addEventListener('visibilitychange', syncTicker);
                    window.addEventListener('resize', applyTickerTiming);

                    if ('ResizeObserver' in window && firstSequence) {
                        const resizeObserver = new ResizeObserver(applyTickerTiming);

                        resizeObserver.observe(firstSequence);
                    }

                    if ('IntersectionObserver' in window) {
                        const observer = new IntersectionObserver((entries) => {
                            isVisible = entries[0]?.isIntersecting ?? true;
                            syncTicker();
                        });

                        observer.observe(carousel);
                    }

                    applyTickerTiming();
                    syncTicker();
                })();
            </script>
        @endif

        <section id="home-categories" class="mt-2 scroll-mt-24" aria-labelledby="home-categories-label">
            <div class="max-w-2xl">
                <p id="home-categories-label" class="text-xs font-semibold uppercase leading-none tracking-widest text-forest-600 dark:text-mint-300">{{ __('Browse by category') }}</p>
            </div>

            <div class="mt-1.5 flex flex-wrap gap-2">
                <a href="#all-products" class="inline-flex items-center gap-2 rounded-full bg-forest-800 px-3.5 py-1.5 text-sm font-semibold leading-none text-white shadow-sm transition hover:bg-forest-700 focus-ring dark:bg-mint-300 dark:text-forest-950 dark:hover:bg-mint-200">
                    <x-info-icon name="bag" class="size-4" />
                    {{ __('All products') }}
                </a>

                @forelse ($categories as $categoryItem)
                    <a href="{{ route('categories.show', $categoryItem) }}" class="inline-flex items-center gap-2 rounded-full border border-sage-300 bg-white/75 px-3.5 py-1.5 text-sm font-medium leading-none text-forest-800 shadow-sm transition hover:border-forest-400 hover:bg-white focus-ring dark:border-white/15 dark:bg-forest-900/60 dark:text-mint-100 dark:hover:border-mint-400 dark:hover:bg-forest-900">
                        <x-info-icon :name="$categoryIcons[$categoryItem->slug] ?? 'bag'" class="size-4" />
                        {{ $categoryItem->name }}
                    </a>
                @empty
                    <x-alert type="warning">{{ __('homepage.categories.empty') }}</x-alert>
                @endforelse
            </div>
        </section>
    @endif

    <section id="all-products" class="mt-2 scroll-mt-24" aria-label="{{ __('Browse products') }}">
        @if ($category !== null)
            <div class="rounded-2xl border border-white/70 bg-white/65 p-3 shadow-sm dark:border-white/10 dark:bg-forest-950/70 sm:p-4">
                <x-page-heading
                    :eyebrow="__('Browse by category')"
                    :title="$category->name"
                    :description="$category->description ?: __('Explore approved pre-loved listings in :category.', ['category' => $category->name])"
                />
            </div>
        @endif

        <div class="mt-1">
            @include('products.partials.filters', [
                'categories' => $categories,
                'locations' => $locations,
                'conditions' => $conditions,
                'categoryCounts' => $categoryCounts,
                'conditionCounts' => $conditionCounts,
                'locationCounts' => $locationCounts,
                'filters' => $filters,
                'category' => $category,
                'formAction' => $formAction,
                'clearFiltersUrl' => $clearFiltersUrl,
                'activeFilters' => $activeFilters,
            ])
        </div>

        @if ($products->isEmpty())
            <x-alert type="warning" class="mt-6 text-center">
                <div class="mx-auto flex max-w-xl flex-col items-center gap-3">
                    <h2 class="text-2xl font-semibold">{{ __('No products found') }}</h2>

                    @if (! empty($filters['q']))
                        <p class="text-base text-forest-700 dark:text-mint-100/80">{{ __('Try fewer words or check the spelling.') }}</p>
                    @elseif ($activeFilters->isNotEmpty())
                        <p class="text-base text-forest-700 dark:text-mint-100/80">{{ __('Try removing a filter to see more items.') }}</p>
                    @else
                        <p class="text-base text-forest-700 dark:text-mint-100/80">{{ __('No listings are available right now. Please check back soon.') }}</p>
                    @endif

                    @if ($activeFilters->isNotEmpty())
                        <div class="flex flex-wrap justify-center gap-3">
                            <a href="{{ $clearFiltersUrl }}" class="inline-flex items-center rounded-full bg-forest-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-forest-800 focus-ring dark:bg-mint-300 dark:text-forest-950 dark:hover:bg-mint-200">{{ __('Clear filters') }}</a>
                            <a href="{{ route('home') }}" class="inline-flex items-center rounded-full border border-forest-200 bg-white/80 px-4 py-2 text-sm font-semibold text-forest-800 transition hover:bg-white focus-ring dark:border-forest-600 dark:bg-forest-900/60 dark:text-mint-100 dark:hover:bg-forest-800">{{ __('Browse all listings') }}</a>
                        </div>
                    @endif
                </div>
            </x-alert>
        @else
            <div class="mt-2">
                <p class="text-xs text-sage-700 dark:text-mint-100/70" aria-live="polite">
                    {{ __('Showing :first to :last of :total items', ['first' => $products->firstItem(), 'last' => $products->lastItem(), 'total' => $products->total()]) }}
                </p>
            </div>

            <div class="mt-2 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($products as $product)
                    @include('products.partials.card', [
                        'product' => $product,
                        'trustBadgesBySellerId' => $trustBadgesBySellerId ?? [],
                    ])
                @endforeach
            </div>

            <div class="mt-6 rounded-[1.5rem] border border-white/70 bg-white/60 p-4 shadow-soft backdrop-blur-xl dark:border-white/10 dark:bg-forest-950/60 sm:p-5">
                {{ $products->links() }}
            </div>
        @endif
    </section>
@endsection
