@extends('layouts.marketplace')

@section('title', $heading.' - '.config('app.name'))

@section('content')
    <x-page-heading
        :eyebrow="__('Report a problem')"
        :title="$heading"
    />

    @php
        $showSuccess = session('status') && ! $errors->any();
        $showOpenReportPanel = ! $showSuccess && $hasOpenReport;
    @endphp

    @if ($showSuccess)
        <section
            aria-labelledby="report-success-heading"
            role="status"
            class="mb-8 grid gap-4 rounded-[1.75rem] border border-mint-300 bg-mint-100/85 p-6 shadow-soft backdrop-blur-2xl dark:border-mint-700/60 dark:bg-forest-900/70 sm:grid-cols-[auto_1fr] sm:p-8"
        >
            <span class="grid size-12 place-items-center rounded-full bg-forest-700 text-white shadow-sm dark:bg-mint-300 dark:text-forest-950">
                <x-info-icon name="check" class="size-6" />
            </span>
            <div class="space-y-2">
                <h2 id="report-success-heading" class="text-xl font-semibold text-forest-900 dark:text-white sm:text-2xl">{{ __('Report submitted successfully') }}</h2>
                <p class="text-sm leading-relaxed text-forest-800 dark:text-mint-100/90">{{ __(session('status')) }}</p>
                <p class="flex items-start gap-2 text-xs text-forest-700 dark:text-mint-100/75">
                    <x-info-icon name="shield" class="mt-0.5 size-4 shrink-0" />
                    <span>{{ __('Reports are confidential. Reporting does not automatically remove a listing.') }}</span>
                </p>
                <div class="pt-2">
                    <x-button as="a" href="{{ $reportableUrl }}" variant="secondary">{{ $reportableBackLabel }}</x-button>
                </div>
            </div>
        </section>
    @elseif ($showOpenReportPanel)
        <section
            aria-labelledby="report-open-heading"
            role="status"
            class="mb-8 grid gap-4 rounded-[1.75rem] border border-sage-200 bg-white/70 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:grid-cols-[auto_1fr] sm:p-8"
        >
            <span class="grid size-12 place-items-center rounded-full bg-sage-200 text-forest-800 dark:bg-forest-800 dark:text-mint-200">
                <x-info-icon name="shield" class="size-6" />
            </span>
            <div class="space-y-3">
                <h2 id="report-open-heading" class="text-xl font-semibold text-forest-900 dark:text-white sm:text-2xl">{{ __('Report already received') }}</h2>
                <p class="text-sm leading-relaxed text-forest-800 dark:text-mint-100/90">{{ __('Your report has already been received and is awaiting review by our team.') }}</p>
                <p class="flex items-start gap-2 text-xs text-forest-700 dark:text-mint-100/75">
                    <x-info-icon name="flag" class="mt-0.5 size-4 shrink-0" />
                    <span>{{ __('You can submit a new report after the current one has been reviewed.') }}</span>
                </p>
                <div class="pt-2">
                    <x-button as="a" href="{{ $reportableUrl }}" variant="secondary">{{ $reportableBackLabel }}</x-button>
                </div>
            </div>
        </section>
    @else
        <x-alert class="mb-6">{{ __('Reports are reviewed by admins. Reporting does not remove a listing automatically.') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert type="error" class="mb-6">{{ $errors->first() }}</x-alert>
    @endif

    @if (! $showSuccess && ! $hasOpenReport)
        <form method="POST" action="{{ $formAction }}" class="grid gap-6 rounded-[1.75rem] border border-white/70 bg-white/65 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
            @csrf

            <fieldset>
                <legend class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Reason') }}</legend>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    @foreach ($reasons as $value => $label)
                        <label for="reason-{{ $value }}" class="flex cursor-pointer items-center gap-2 rounded-xl border border-sage-200 bg-white/80 px-3 py-3 text-sm text-forest-800 transition hover:bg-white focus-within:border-forest-600 dark:border-white/15 dark:bg-white/5 dark:text-mint-100 dark:focus-within:border-mint-300">
                            <input
                                id="reason-{{ $value }}"
                                type="radio"
                                name="reason"
                                value="{{ $value }}"
                                @checked(old('reason') === (string) $value)
                                required
                                class="size-4 accent-forest-700 focus-ring dark:accent-mint-300"
                            >
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('reason')
                    <p class="mt-2 text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="space-y-2">
                <label for="explanation" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Optional explanation') }}</label>
                <textarea id="explanation" name="explanation" rows="5" maxlength="1000" aria-describedby="explanation-help" class="block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">{{ old('explanation') }}</textarea>
                <p id="explanation-help" class="text-xs text-sage-700 dark:text-mint-100/70">{{ __('Describe the issue clearly. Do not include private payment details.') }}</p>
                @error('explanation')
                    <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-wrap gap-3 border-t border-sage-200 pt-6 dark:border-white/10">
                <x-gradient-button type="submit">{{ __('Submit report') }}</x-gradient-button>
                <x-button as="a" href="{{ route('home') }}" variant="secondary">{{ __('Cancel') }}</x-button>
            </div>
        </form>
    @endif
@endsection
