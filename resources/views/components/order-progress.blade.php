@props(['current' => null])

@php
    $steps = [
        __('Order placed'),
        __('Seller confirms or rejects'),
        __('Pickup or delivery arranged'),
        __('Cash paid and recorded'),
        __('Buyer confirms receipt'),
        __('Order completed'),
    ];
@endphp

<section {{ $attributes->merge(['class' => 'grid gap-4 rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/40 sm:p-5']) }}>
    <h2 class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('What happens next') }}</h2>
    <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($steps as $index => $step)
            @php($stepNumber = $index + 1)
            <li
                @class([
                    'flex items-start gap-3 rounded-xl border px-3 py-2.5 text-sm',
                    'border-mint-400 bg-mint-50 text-forest-800 dark:border-mint-500/50 dark:bg-mint-500/10 dark:text-white' => $current === $stepNumber,
                    'border-sage-200 bg-white/60 text-forest-700 dark:border-white/10 dark:bg-forest-900/30 dark:text-sage-200' => $current !== $stepNumber,
                ])
                @if ($current === $stepNumber) aria-current="step" @endif
            >
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-forest-700 text-xs font-bold text-white dark:bg-mint-400 dark:text-forest-950">{{ $stepNumber }}</span>
                <span>{{ $step }}</span>
            </li>
        @endforeach
    </ol>
</section>
