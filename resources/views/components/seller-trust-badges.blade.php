@props([
    'badges' => [],
])

@php
    $badgeLabels = [
        \App\Models\User::BADGE_VERIFIED => __('Verified Seller'),
        \App\Models\User::BADGE_TRUSTED => __('Trusted Seller'),
        \App\Models\User::BADGE_TOP_RATED => __('Top Rated Seller'),
    ];

    $badgeTones = [
        \App\Models\User::BADGE_VERIFIED => 'mint',
        \App\Models\User::BADGE_TRUSTED => 'forest',
        \App\Models\User::BADGE_TOP_RATED => 'cream',
    ];
@endphp

@foreach ($badges as $badge)
    @if (isset($badgeLabels[$badge]))
        <x-badge :tone="$badgeTones[$badge] ?? 'sage'">{{ $badgeLabels[$badge] }}</x-badge>
    @endif
@endforeach
