@extends('layouts.marketplace')

@section('title', __('Seller analytics').' - '.config('app.name'))

@section('content')
    <x-page-heading
        :eyebrow="__('Seller workspace')"
        :title="__('Seller analytics')"
        :description="__('Review sales, listings, favorites, messages, and promotion performance.')"
    />

    <x-account-tabs active="analytics" />

    @if ($errors->any())
        <x-alert type="error" class="mb-6">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    <form method="GET" action="{{ route('seller.analytics.index') }}" class="mb-6 grid gap-4 rounded-[1.75rem] border border-white/70 bg-white/65 p-5 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:grid-cols-2 lg:grid-cols-[minmax(0,14rem)_minmax(0,12rem)_minmax(0,12rem)_auto] lg:items-end">
        <div>
            <label for="period" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Date range') }}</label>
            <select id="period" name="period" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">
                @foreach ($periods as $value => $label)
                    <option value="{{ $value }}" @selected($period === (string) $value)>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="from" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Start date') }}</label>
            <input id="from" name="from" type="date" value="{{ request()->input('from') }}" max="{{ today()->toDateString() }}" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">
        </div>

        <div>
            <label for="to" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('End date') }}</label>
            <input id="to" name="to" type="date" value="{{ request()->input('to') }}" max="{{ today()->toDateString() }}" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">
        </div>

        <x-button type="submit" variant="secondary" class="w-full lg:w-auto">{{ __('Filter') }}</x-button>
    </form>

    <p class="mb-6 text-sm text-sage-700 dark:text-mint-100/70">{{ __('Showing: :range', ['range' => $dateRange['label']]) }}</p>

    <section class="mb-8" aria-labelledby="sales-performance-heading">
        <h2 id="sales-performance-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Sales performance') }}</h2>

        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ([
                ['label' => __('Completed orders'), 'value' => $sales['completedOrders']],
                ['label' => __('Completed sales'), 'value' => $sales['completedSales']],
                ['label' => __('Pending orders'), 'value' => $sales['pendingOrders']],
                ['label' => __('Cancelled orders'), 'value' => $sales['cancelledOrders']],
                ['label' => __('Completed sales value'), 'value' => $sales['completedSalesValue']],
                ['label' => __('Average completed sale value'), 'value' => $sales['averageCompletedSaleValue']],
            ] as $salesCard)
                <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ $salesCard['label'] }}</dt>
                    <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ $salesCard['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="mb-8" aria-labelledby="listing-overview-heading">
        <h2 id="listing-overview-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Listing overview') }}</h2>

        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            @foreach ([
                ['label' => __('Active listings'), 'value' => $listings['active']],
                ['label' => __('Pending listings'), 'value' => $listings['pending']],
                ['label' => __('Archived listings'), 'value' => $listings['archived']],
            ] as $listingCard)
                <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ $listingCard['label'] }}</dt>
                    <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ $listingCard['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <div class="mb-8 grid gap-6 xl:grid-cols-2">
        <section aria-labelledby="favorite-products-heading">
            <h2 id="favorite-products-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Most favorited products') }}</h2>

            <div class="brand-panel overflow-hidden border border-white/70 bg-white/65 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
                @if ($favoriteProducts->isEmpty())
                    <p class="px-5 py-6 text-sm text-sage-700 dark:text-mint-100/70">{{ __('No favorites in this period.') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[420px] text-left text-sm">
                            <thead class="border-b border-sage-200 bg-sage-100/70 text-xs font-semibold uppercase tracking-widest text-forest-700 dark:border-white/10 dark:bg-forest-900/60 dark:text-mint-200">
                                <tr>
                                    <th scope="col" class="px-5 py-4">{{ __('Product') }}</th>
                                    <th scope="col" class="px-5 py-4">{{ __('Favorites') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-sage-200 dark:divide-white/10">
                                @foreach ($favoriteProducts as $favoriteProduct)
                                    <tr class="transition hover:bg-cream-50/70 dark:hover:bg-forest-900/40">
                                        <td class="px-5 py-4">
                                            <a href="{{ route('seller.products.show', $favoriteProduct['id']) }}" class="font-semibold text-forest-900 hover:underline focus-ring dark:text-white">{{ $favoriteProduct['title'] }}</a>
                                        </td>
                                        <td class="px-5 py-4 text-forest-800 dark:text-mint-100">{{ $favoriteProduct['count'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        <section aria-labelledby="message-products-heading">
            <h2 id="message-products-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Most messaged products') }}</h2>

            <div class="brand-panel overflow-hidden border border-white/70 bg-white/65 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
                @if ($messageProducts->isEmpty())
                    <p class="px-5 py-6 text-sm text-sage-700 dark:text-mint-100/70">{{ __('No messages in this period.') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[420px] text-left text-sm">
                            <thead class="border-b border-sage-200 bg-sage-100/70 text-xs font-semibold uppercase tracking-widest text-forest-700 dark:border-white/10 dark:bg-forest-900/60 dark:text-mint-200">
                                <tr>
                                    <th scope="col" class="px-5 py-4">{{ __('Product') }}</th>
                                    <th scope="col" class="px-5 py-4">{{ __('Messages') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-sage-200 dark:divide-white/10">
                                @foreach ($messageProducts as $messageProduct)
                                    <tr class="transition hover:bg-cream-50/70 dark:hover:bg-forest-900/40">
                                        <td class="px-5 py-4">
                                            <a href="{{ route('seller.products.show', $messageProduct['id']) }}" class="font-semibold text-forest-900 hover:underline focus-ring dark:text-white">{{ $messageProduct['title'] }}</a>
                                        </td>
                                        <td class="px-5 py-4 text-forest-800 dark:text-mint-100">{{ $messageProduct['count'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
    </div>

    <section aria-labelledby="promotion-performance-heading">
        <h2 id="promotion-performance-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Promotion performance') }}</h2>

        <dl class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-2">
            @foreach ([
                ['label' => __('Active promotions'), 'value' => $promotions['active']],
                ['label' => __('Expired promotions'), 'value' => $promotions['expired']],
            ] as $promotionCard)
                <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ $promotionCard['label'] }}</dt>
                    <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ $promotionCard['value'] }}</dd>
                </div>
            @endforeach
        </dl>

        <div class="mb-6 brand-panel overflow-hidden border border-white/70 bg-white/65 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
            <h3 class="border-b border-sage-200 bg-sage-100/70 px-5 py-4 text-sm font-semibold uppercase tracking-widest text-forest-700 dark:border-white/10 dark:bg-forest-900/60 dark:text-mint-200">{{ __('Promotion package distribution') }}</h3>

            @if ($promotions['packages']->isEmpty())
                <p class="px-5 py-6 text-sm text-sage-700 dark:text-mint-100/70">{{ __('No promotions in this period.') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[420px] text-left text-sm">
                        <thead class="border-b border-sage-200 text-xs font-semibold uppercase tracking-widest text-forest-700 dark:border-white/10 dark:text-mint-200">
                            <tr>
                                <th scope="col" class="px-5 py-4">{{ __('Promotion package') }}</th>
                                <th scope="col" class="px-5 py-4">{{ __('Promotions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sage-200 dark:divide-white/10">
                            @foreach ($promotions['packages'] as $package)
                                <tr class="transition hover:bg-cream-50/70 dark:hover:bg-forest-900/40">
                                    <td class="px-5 py-4 font-semibold text-forest-900 dark:text-white">{{ ucfirst($package['code']) }}</td>
                                    <td class="px-5 py-4 text-forest-800 dark:text-mint-100">{{ $package['count'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="brand-panel overflow-hidden border border-white/70 bg-white/65 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
            <h3 class="border-b border-sage-200 bg-sage-100/70 px-5 py-4 text-sm font-semibold uppercase tracking-widest text-forest-700 dark:border-white/10 dark:bg-forest-900/60 dark:text-mint-200">{{ __('Promoted product performance') }}</h3>

            @if ($promotions['products']->isEmpty())
                <p class="px-5 py-6 text-sm text-sage-700 dark:text-mint-100/70">{{ __('No promoted products in this period.') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-left text-sm">
                        <thead class="border-b border-sage-200 text-xs font-semibold uppercase tracking-widest text-forest-700 dark:border-white/10 dark:text-mint-200">
                            <tr>
                                <th scope="col" class="px-5 py-4">{{ __('Product') }}</th>
                                <th scope="col" class="px-5 py-4">{{ __('Promotions') }}</th>
                                <th scope="col" class="px-5 py-4">{{ __('Completed sales value') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sage-200 dark:divide-white/10">
                            @foreach ($promotions['products'] as $promotedProduct)
                                <tr class="transition hover:bg-cream-50/70 dark:hover:bg-forest-900/40">
                                    <td class="px-5 py-4">
                                        <a href="{{ route('seller.products.show', $promotedProduct['id']) }}" class="font-semibold text-forest-900 hover:underline focus-ring dark:text-white">{{ $promotedProduct['title'] }}</a>
                                    </td>
                                    <td class="px-5 py-4 text-forest-800 dark:text-mint-100">{{ $promotedProduct['promotions'] }}</td>
                                    <td class="px-5 py-4 text-forest-800 dark:text-mint-100">{{ $promotedProduct['completedSalesValue'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endsection
