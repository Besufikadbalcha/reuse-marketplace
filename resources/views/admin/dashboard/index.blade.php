@extends('layouts.marketplace')

@section('title', __('Dashboard').' - '.config('app.name'))

@section('content')
    <x-page-heading
        :eyebrow="__('Admin moderation')"
        :title="__('Dashboard')"
        :description="__('Monitor recent moderation, listings, orders, promotions, reports, and disputes from one place.')"
    />

    <section class="mb-8" aria-labelledby="admin-overview-heading">
        <h2 id="admin-overview-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Overview') }}</h2>

        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach ([
                ['label' => __('Total users'), 'value' => $metrics['users']['total']],
                ['label' => __('Active sellers'), 'value' => $metrics['sellers']['active']],
                ['label' => __('Orders'), 'value' => $metrics['orders']['total']],
                ['label' => __('Completion rate'), 'value' => $metrics['orders']['completionRate']],
            ] as $card)
                <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ $card['label'] }}</dt>
                    <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ $card['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <div class="mb-8 grid gap-6 xl:grid-cols-2">
        <section aria-labelledby="listing-health-heading">
            <h2 id="listing-health-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Listing health') }}</h2>

            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach ([
                    ['label' => __('Approved listings'), 'value' => $metrics['listings']['approved']],
                    ['label' => __('Pending listings'), 'value' => $metrics['listings']['pending']],
                    ['label' => __('Archived listings'), 'value' => $metrics['listings']['archived']],
                ] as $card)
                    <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                        <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ $card['label'] }}</dt>
                        <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ $card['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section aria-labelledby="order-performance-heading">
            <h2 id="order-performance-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Order performance') }}</h2>

            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ([
                    ['label' => __('Completed orders'), 'value' => $metrics['orders']['completed']],
                    ['label' => __('Unresolved disputes'), 'value' => $metrics['disputes']['unresolved']],
                ] as $card)
                    <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                        <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ $card['label'] }}</dt>
                        <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ $card['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>

    <section class="mb-8" aria-labelledby="promotion-safety-heading">
        <h2 id="promotion-safety-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Promotion and safety') }}</h2>

        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach ([
                ['label' => __('Active promotions'), 'value' => $metrics['promotions']['active']],
                ['label' => __('Pending promotion reviews'), 'value' => $metrics['promotions']['pending']],
                ['label' => __('Promotion revenue'), 'value' => $metrics['promotions']['revenue']],
                ['label' => __('Open product reports'), 'value' => $metrics['reports']['openProducts']],
                ['label' => __('Unresolved disputes'), 'value' => $metrics['disputes']['unresolved']],
            ] as $card)
                <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/50">
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ $card['label'] }}</dt>
                    <dd class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ $card['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="mb-8" aria-labelledby="quick-actions-heading">
        <h2 id="quick-actions-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Quick actions') }}</h2>

        <div class="flex flex-wrap gap-3">
            <x-button as="a" href="{{ route('admin.products.index') }}" variant="secondary" compact>{{ __('Review listings') }}</x-button>
            <x-button as="a" href="{{ route('admin.sellers.index') }}" variant="secondary" compact>{{ __('Review sellers') }}</x-button>
            <x-button as="a" href="{{ route('admin.promotions.index') }}" variant="secondary" compact>{{ __('Review promotions') }}</x-button>
            <x-button as="a" href="{{ route('admin.orders.index') }}" variant="secondary" compact>{{ __('Review orders') }}</x-button>
            <x-button as="a" href="{{ route('admin.reports.index') }}" variant="secondary" compact>{{ __('Review reports') }}</x-button>
        </div>
    </section>

    <section aria-labelledby="recent-activity-heading">
        <h2 id="recent-activity-heading" class="mb-4 text-xl font-semibold text-forest-900 dark:text-white">{{ __('Recent activity') }}</h2>

        <div class="brand-panel overflow-hidden border border-white/70 bg-white/65 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
            @if ($recentActivity === [])
                <p class="px-5 py-6 text-sm text-sage-700 dark:text-mint-100/70">{{ __('No recent admin activity.') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-left text-sm">
                        <thead class="border-b border-sage-200 bg-sage-100/70 text-xs font-semibold uppercase tracking-widest text-forest-700 dark:border-white/10 dark:bg-forest-900/60 dark:text-mint-200">
                            <tr>
                                <th scope="col" class="px-5 py-4">{{ __('Time') }}</th>
                                <th scope="col" class="px-5 py-4">{{ __('Activity') }}</th>
                                <th scope="col" class="px-5 py-4">{{ __('Details') }}</th>
                                <th scope="col" class="px-5 py-4">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sage-200 dark:divide-white/10">
                            @foreach ($recentActivity as $activity)
                                <tr class="transition hover:bg-cream-50/70 dark:hover:bg-forest-900/40">
                                    <td class="whitespace-nowrap px-5 py-4 text-sage-700 dark:text-mint-100/70">{{ $activity['occurredAt']?->format('Y-m-d H:i') }}</td>
                                    <td class="px-5 py-4 font-semibold text-forest-900 dark:text-white">{{ $activity['label'] }}</td>
                                    <td class="px-5 py-4 text-forest-800 dark:text-mint-100">{{ __($activity['descriptionKey'], $activity['descriptionParams']) }}</td>
                                    <td class="px-5 py-4">
                                        <a href="{{ $activity['url'] }}" class="rounded-full px-2 py-1 text-sm font-medium text-forest-700 hover:bg-sage-100 hover:underline focus-ring dark:text-mint-100 dark:hover:bg-forest-800">{{ __('View details') }}</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endsection
