@extends('layouts.marketplace')

@section('title', __('Seller reputation insights').' - '.config('app.name'))

@section('content')
    @php
        $ratingLabels = [
            1 => __('1 star'),
            2 => __('2 stars'),
            3 => __('3 stars'),
            4 => __('4 stars'),
            5 => __('5 stars'),
        ];

        $badgeLabels = [
            \App\Models\User::BADGE_VERIFIED => __('Verified Seller'),
            \App\Models\User::BADGE_TRUSTED => __('Trusted Seller'),
            \App\Models\User::BADGE_TOP_RATED => __('Top Rated Seller'),
        ];
    @endphp

    <x-page-heading
        :eyebrow="__('Seller workspace')"
        :title="__('Seller reputation insights')"
        :description="__('Review verified-transaction ratings, trends, feedback, and badge progress.')"
    />

    <x-account-tabs active="reputation" />

    @if (! $summary['hasActivity'])
        <x-alert type="warning" class="mb-6">
            {{ __('No verified seller activity yet. Complete a verified cash handover and buyer confirmation to start building your reputation.') }}
        </x-alert>
    @endif

    <p class="mb-6 text-sm text-sage-700 dark:text-mint-100/70">{{ __('These figures use only verified-transaction reviews and may differ from the overall rating shown on your public profile.') }}</p>

    <section class="mb-8" aria-labelledby="reputation-summary-heading">
        <h2 id="reputation-summary-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Reputation summary') }}</h2>

        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Average rating') }}</dt>
                <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ number_format($summary['average'], 1) }} / 5</dd>
            </div>
            <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Verified-transaction reviews') }}</dt>
                <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ $summary['reviewCount'] }}</dd>
            </div>
            <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Verified completed transactions') }}</dt>
                <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ $summary['verifiedCount'] }}</dd>
            </div>
        </dl>
    </section>

    <div class="mb-8 grid gap-6 xl:grid-cols-2">
        <section aria-labelledby="rating-breakdown-heading">
            <h2 id="rating-breakdown-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Rating breakdown') }}</h2>

            <div class="brand-panel overflow-hidden border border-white/70 bg-white/65 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
                <dl class="divide-y divide-sage-200 dark:divide-white/10">
                    @foreach ($ratingLabels as $rating => $label)
                        <div class="flex items-center justify-between gap-4 px-5 py-3">
                            <dt class="text-sm text-sage-700 dark:text-mint-100">{{ $label }}</dt>
                            <dd class="text-sm font-semibold text-forest-900 dark:text-white">{{ $summary['breakdown'][$rating] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        <section aria-labelledby="monthly-trend-heading">
            <h2 id="monthly-trend-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Monthly review trend') }}</h2>

            <div class="brand-panel overflow-hidden border border-white/70 bg-white/65 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[420px] text-left text-sm">
                        <thead class="border-b border-sage-200 bg-sage-100/70 text-xs font-semibold uppercase tracking-widest text-forest-700 dark:border-white/10 dark:bg-forest-900/60 dark:text-mint-200">
                            <tr>
                                <th scope="col" class="px-5 py-4">{{ __('Month') }}</th>
                                <th scope="col" class="px-5 py-4">{{ __('Reviews') }}</th>
                                <th scope="col" class="px-5 py-4">{{ __('Average') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sage-200 dark:divide-white/10">
                            @foreach ($trend as $month)
                                <tr class="transition hover:bg-cream-50/70 dark:hover:bg-forest-900/40">
                                    <td class="px-5 py-4 font-semibold text-forest-900 dark:text-white">{{ $month['label'] }}</td>
                                    <td class="px-5 py-4 text-forest-800 dark:text-mint-100">{{ $month['reviews'] }}</td>
                                    <td class="px-5 py-4 text-forest-800 dark:text-mint-100">{{ $month['average'] === null ? '—' : number_format($month['average'], 1) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>

    <section class="mb-8" aria-labelledby="recent-feedback-heading">
        <h2 id="recent-feedback-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Recent verified feedback') }}</h2>

        <div class="brand-panel overflow-hidden border border-white/70 bg-white/65 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
            @if ($recentFeedback->isEmpty())
                <p class="px-5 py-6 text-sm text-sage-700 dark:text-mint-100/70">{{ __('No verified-transaction reviews yet.') }}</p>
            @else
                <div class="grid gap-4 p-5 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($recentFeedback as $feedback)
                        <article class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                            <p class="text-sm font-semibold text-forest-900 dark:text-white">{{ __(':rating out of 5', ['rating' => $feedback['rating']]) }}</p>
                            <p class="mt-2 text-sm text-sage-700 dark:text-mint-100">{{ $feedback['body'] !== '' ? $feedback['body'] : __('No written feedback.') }}</p>
                            <p class="mt-3 text-xs text-forest-600 dark:text-mint-300">{{ __('by :name', ['name' => $feedback['buyerName']]) }} · {{ $feedback['date'] }}</p>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="mb-8" aria-labelledby="badge-progress-heading">
        <h2 id="badge-progress-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Badge progress') }}</h2>

        <div class="grid gap-4 md:grid-cols-3">
            @foreach (\App\Models\User::BADGES as $badge)
                @php($progress = $badgeProgress[$badge])

                <div class="rounded-2xl border border-sage-200 bg-white/70 p-5 dark:border-white/10 dark:bg-forest-900/50">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-base font-semibold text-forest-900 dark:text-white">{{ $badgeLabels[$badge] }}</h3>
                        <x-badge :tone="$progress['earned'] ? 'mint' : 'sage'">{{ $progress['earned'] ? __('Earned') : __('In progress') }}</x-badge>
                    </div>

                    <ul class="mt-4 space-y-2 text-sm text-sage-700 dark:text-mint-100">
                        @if ($progress['requirements']['transactions'] > 0)
                            <li>{{ __('At least :count verified completed transactions', ['count' => $progress['requirements']['transactions']]) }}</li>
                        @endif
                        @if ($progress['requirements']['reviews'] > 0)
                            <li>{{ __('At least :count verified-transaction reviews', ['count' => $progress['requirements']['reviews']]) }}</li>
                        @endif
                        @if ($progress['requirements']['rating'] > 0.0)
                            <li>{{ __('Average rating of :rating or higher', ['rating' => number_format($progress['requirements']['rating'], 1)]) }}</li>
                        @endif
                    </ul>

                    @unless ($progress['earned'])
                        <div class="mt-4 space-y-1 text-xs font-semibold text-forest-700 dark:text-mint-300">
                            @if ($progress['remaining']['transactions'] > 0)
                                <p>{{ __(':count more verified transactions needed', ['count' => $progress['remaining']['transactions']]) }}</p>
                            @endif
                            @if ($progress['remaining']['reviews'] > 0)
                                <p>{{ __(':count more verified reviews needed', ['count' => $progress['remaining']['reviews']]) }}</p>
                            @endif
                            @unless ($progress['met']['rating'])
                                <p>{{ __('Rating needs :rating or higher', ['rating' => number_format($progress['requirements']['rating'], 1)]) }}</p>
                            @endunless
                        </div>
                    @endunless
                </div>
            @endforeach
        </div>
    </section>

    <section aria-labelledby="improvement-insights-heading">
        <h2 id="improvement-insights-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Improvement insights') }}</h2>

        <ul class="grid gap-3 md:grid-cols-2">
            @foreach ($insights as $insight)
                <li class="rounded-2xl border border-sage-200 bg-white/70 p-4 text-sm text-sage-700 dark:border-white/10 dark:bg-forest-900/50 dark:text-mint-100">{{ $insight }}</li>
            @endforeach
        </ul>
    </section>
@endsection
