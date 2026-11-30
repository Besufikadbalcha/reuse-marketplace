@extends('layouts.marketplace')

@section('title', __('Review report').' - '.config('app.name'))

@section('content')
    <div class="mb-6">
        <x-button as="a" href="{{ route('admin.reports.index') }}" variant="ghost" class="-ml-3">
            <span aria-hidden="true">&larr;</span>
            {{ __('Back to report queue') }}
        </x-button>
    </div>

    @if (session('status'))
        <x-alert class="mb-6">{{ __(session('status')) }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert type="error" class="mb-6">{{ __(session('error')) }}</x-alert>
    @endif

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="brand-panel min-w-0 border border-white/70 bg-white/65 p-6 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
            <x-page-heading
                :eyebrow="__('Admin moderation')"
                :title="__('Review report')"
            />

            <dl class="mt-6 grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Reporter') }}</dt>
                    <dd class="mt-1 text-sm font-medium text-forest-900 dark:text-white">{{ $report->reporter?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Type') }}</dt>
                    <dd class="mt-1 text-sm font-medium text-forest-900 dark:text-white">{{ __($report->targetTypeLabel()) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Item or seller') }}</dt>
                    <dd class="mt-1 text-sm font-medium text-forest-900 dark:text-white">{{ $report->targetTitle() }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Reason') }}</dt>
                    <dd class="mt-1"><x-badge tone="cream">{{ __($report->reasonLabel()) }}</x-badge></dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Status') }}</dt>
                    <dd class="mt-1"><x-badge :tone="$report->statusTone()">{{ __($report->statusLabel()) }}</x-badge></dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Outcome') }}</dt>
                    <dd class="mt-1">
                        @if ($report->resolution)
                            <x-badge :tone="$report->resolutionTone()">{{ __($report->resolutionLabel()) }}</x-badge>
                        @else
                            <span class="text-sm text-forest-800 dark:text-mint-100">—</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Submitted') }}</dt>
                    <dd class="mt-1 text-sm text-forest-800 dark:text-mint-100">{{ $report->created_at?->format('Y-m-d H:i') }}</dd>
                </div>
            </dl>

            <div class="mt-6 border-t border-sage-200 pt-6 dark:border-white/10">
                <h2 class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Explanation') }}</h2>
                <p class="mt-2 whitespace-pre-line text-base leading-relaxed text-forest-800 dark:text-mint-100/85">{{ $report->explanation ?: __('Not provided') }}</p>
            </div>

            @if ($report->product)
                <section class="mt-6 border-t border-sage-200 pt-6 dark:border-white/10">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Reported product details') }}</h2>
                        <x-badge :tone="match ($report->product->status) { 'approved' => 'mint', 'pending' => 'cream', 'rejected' => 'blush', default => 'sage' }">{{ __(ucfirst((string) $report->product->status)) }}</x-badge>
                        @if ($report->product->isArchived())
                            <x-badge tone="sage">{{ __('Archived') }}</x-badge>
                        @endif
                    </div>

                    @if ($report->product->images->isNotEmpty())
                        <div class="mt-4 flex gap-3 overflow-x-auto pb-2">
                            @foreach ($report->product->images as $image)
                                <img src="{{ $image->adminUrl() }}" alt="{{ __('View image :number', ['number' => $loop->iteration]) }}" loading="lazy" class="size-24 shrink-0 rounded-2xl border border-sage-200 object-cover dark:border-white/10">
                            @endforeach
                        </div>
                    @else
                        <p class="mt-4 text-sm text-sage-700 dark:text-mint-100/70">{{ __('No images provided.') }}</p>
                    @endif

                    <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Seller') }}</dt>
                            <dd class="mt-1 text-sm font-medium text-forest-900 dark:text-white">{{ $report->product->seller?->name ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Listing status') }}</dt>
                            <dd class="mt-1 text-sm font-medium text-forest-900 dark:text-white">{{ __(ucfirst((string) $report->product->status)) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Category') }}</dt>
                            <dd class="mt-1 text-sm font-medium text-forest-900 dark:text-white">{{ $report->product->category?->name ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Condition') }}</dt>
                            <dd class="mt-1 text-sm font-medium text-forest-900 dark:text-white">{{ $report->product->conditionLabel() }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Price') }}</dt>
                            <dd class="mt-1 text-sm font-medium text-forest-900 dark:text-white">{{ $report->product->formattedPrice() }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Location') }}</dt>
                            <dd class="mt-1 text-sm font-medium text-forest-900 dark:text-white">{{ $report->product->location?->name ?? '—' }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4">
                        <h3 class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Description') }}</h3>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-forest-800 dark:text-mint-100/85">{{ $report->product->description ?: __('Not provided') }}</p>
                    </div>
                </section>
            @endif

            @if ($report->reviewer || $report->reviewed_at || $report->review_note)
                <div class="mt-6 space-y-1 border-t border-sage-200 pt-6 text-sm text-forest-700 dark:border-white/10 dark:text-mint-100/80">
                    <h2 class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Review') }}</h2>
                    @if ($report->reviewer)
                        <p class="mt-2">{{ __('Reviewed by :name', ['name' => $report->reviewer->name]) }}</p>
                    @endif
                    @if ($report->reviewed_at)
                        <p>{{ __('Reviewed :date', ['date' => $report->reviewed_at->format('Y-m-d H:i')]) }}</p>
                    @endif
                    @if ($report->resolution)
                        <p>{{ __('Resolution') }}: {{ __($report->resolutionLabel()) }}</p>
                    @endif
                    @if ($report->review_note)
                        <p class="whitespace-pre-line">{{ __('Internal review reason') }}: {{ $report->review_note }}</p>
                    @endif
                </div>
            @endif
        </section>

        <aside class="grid content-start gap-6">
            @if ($report->status === 'open')
                <form method="POST" action="{{ route('admin.reports.dismiss', $report) }}" class="grid gap-4 rounded-[1.75rem] border border-white/70 bg-white/65 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
                    @csrf

                    <div class="space-y-1">
                        <h2 class="text-sm font-semibold text-forest-900 dark:text-white">{{ __('Dismiss this report?') }}</h2>
                        <p class="text-xs text-sage-700 dark:text-mint-100/70">{{ __('Dismissal closes the report without changing the listing.') }}</p>
                    </div>

                    <div class="space-y-2">
                        <label for="dismiss_reason" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Dismiss reason') }}</label>
                        <p id="dismiss_reason-help" class="text-xs text-sage-700 dark:text-mint-100/70">{{ __('This reason is internal and will not be shown to the reporter or seller.') }}</p>
                        <textarea id="dismiss_reason" name="dismiss_reason" rows="3" minlength="10" maxlength="500" required aria-describedby="dismiss_reason-help" class="block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">{{ old('dismiss_reason') }}</textarea>
                        @error('dismiss_reason')
                            <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2">
                        <label for="confirm_dismiss" class="flex items-start gap-3 rounded-2xl border border-sage-200 bg-white/70 p-4 text-sm dark:border-white/10 dark:bg-forest-900/50">
                            <input id="confirm_dismiss" type="checkbox" name="confirm_dismiss" value="1" @checked(old('confirm_dismiss') === '1') class="mt-1 size-4 rounded-md border-sage-300 accent-forest-700 focus-ring dark:border-white/20">
                            <span class="font-medium text-forest-900 dark:text-white">{{ __('Confirm this dismissal and reason are correct.') }}</span>
                        </label>
                        @error('confirm_dismiss')
                            <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <x-button type="submit" variant="secondary" class="w-full">{{ __('Dismiss report') }}</x-button>
                </form>

                <form method="POST" action="{{ route('admin.reports.review', $report) }}" class="grid gap-4 rounded-[1.75rem] border border-white/70 bg-white/65 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
                    @csrf

                    <div class="space-y-2">
                        <label for="resolution" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Resolution') }}</label>
                        <select id="resolution" name="resolution" required class="block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">
                            <option value="">{{ __('Select a resolution') }}</option>
                            @foreach (\App\Models\Report::RESOLUTIONS as $value => $label)
                                <option value="{{ $value }}" @selected(old('resolution') === (string) $value)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        @error('resolution')
                            <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2">
                        <label for="note" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Internal review reason') }}</label>
                        <p id="note-help" class="text-xs text-sage-700 dark:text-mint-100/70">{{ __('This note is internal and will not be shown to reporters or sellers.') }}</p>
                        <textarea id="note" name="note" rows="4" minlength="10" maxlength="1000" required aria-describedby="note-help" class="block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">{{ old('note') }}</textarea>
                        @error('note')
                            <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2">
                        <label for="confirm_review" class="flex items-start gap-3 rounded-2xl border border-sage-200 bg-white/70 p-4 text-sm dark:border-white/10 dark:bg-forest-900/50">
                            <input id="confirm_review" type="checkbox" name="confirm_review" value="1" @checked(old('confirm_review') === '1') class="mt-1 size-4 rounded-md border-sage-300 accent-forest-700 focus-ring dark:border-white/20">
                            <span class="font-medium text-forest-900 dark:text-white">{{ __('Confirm this review decision and reason are correct.') }}</span>
                        </label>
                        @error('confirm_review')
                            <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <x-gradient-button type="submit">{{ __('Mark as reviewed') }}</x-gradient-button>
                </form>
            @else
                <x-alert>{{ __('This report has already been reviewed.') }}</x-alert>
            @endif

            @if ($report->product && ! $report->product->isArchived() && in_array($report->product->status, [\App\Models\Product::STATUS_PENDING, \App\Models\Product::STATUS_APPROVED], true))
                <form method="POST" action="{{ route('admin.reports.archive', $report) }}" class="grid gap-4 rounded-[1.75rem] border border-white/70 bg-white/65 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
                    @csrf

                    <div class="space-y-1">
                        <h2 class="text-sm font-semibold text-forest-900 dark:text-white">{{ __('Archive this reported listing?') }}</h2>
                        <p class="text-xs text-sage-700 dark:text-mint-100/70">{{ __('Archiving hides the listing from the public catalog while preserving its report, order, payment, and listing history.') }}</p>
                    </div>

                    <div class="space-y-2">
                        <label for="archive_reason" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Archive reason') }}</label>
                        <p id="archive_reason-help" class="text-xs text-sage-700 dark:text-mint-100/70">{{ __('This reason is recorded in the moderation history and is not shown to the reporter.') }}</p>
                        <textarea id="archive_reason" name="reason" rows="3" minlength="10" maxlength="500" required aria-describedby="archive_reason-help" class="block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">{{ old('reason') }}</textarea>
                        @error('reason')
                            <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2">
                        <label for="confirm_archive" class="flex items-start gap-3 rounded-2xl border border-sage-200 bg-white/70 p-4 text-sm dark:border-white/10 dark:bg-forest-900/50">
                            <input id="confirm_archive" type="checkbox" name="confirm_archive" value="1" @checked(old('confirm_archive') === '1') class="mt-1 size-4 rounded-md border-sage-300 accent-forest-700 focus-ring dark:border-white/20">
                            <span class="font-medium text-forest-900 dark:text-white">{{ __('Confirm this archive action and reason are correct.') }}</span>
                        </label>
                        @error('confirm_archive')
                            <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <x-gradient-button type="submit">{{ __('Archive listing') }}</x-gradient-button>
                </form>
            @endif

            @if ($report->product || $report->reportedUser)
                <div class="grid gap-3 rounded-[1.75rem] border border-white/70 bg-white/65 p-6 text-sm shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
                    <p class="text-xs text-sage-700 dark:text-mint-100/70">{{ __('Use the existing moderation screens for other actions. Reviewing a report does not change a listing automatically.') }}</p>
                    @if ($report->product)
                        <x-button as="a" href="{{ route('admin.products.show', $report->product) }}" variant="secondary" class="w-full">{{ __('Open listing moderation') }}</x-button>
                    @endif
                    @if ($report->reportedUser)
                        <x-button as="a" href="{{ route('admin.sellers.show', $report->reportedUser) }}" variant="secondary" class="w-full">{{ __('Open seller moderation') }}</x-button>
                    @endif
                </div>
            @endif
        </aside>
    </div>
@endsection
