@extends('layouts.marketplace')

@section('title', __('Report queue').' - '.config('app.name'))

@section('content')
    <x-page-heading
        :eyebrow="__('Admin moderation')"
        :title="__('Report queue')"
        :description="__('Review submitted reports and decide how to respond.')"
    />

    @if (session('status'))
        <x-alert class="mb-6">{{ __(session('status')) }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert type="error" class="mb-6">{{ __(session('error')) }}</x-alert>
    @endif

    <form method="GET" action="{{ route('admin.reports.index') }}" class="mb-6 grid gap-4 rounded-[1.75rem] border border-white/70 bg-white/65 p-5 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 md:grid-cols-2 lg:grid-cols-4 lg:items-end">
        <div>
            <label for="status" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Status') }}</label>
            <select id="status" name="status" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">
                @foreach ($statusFilters as $value => $label)
                    <option value="{{ $value }}" @selected((string) $status === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="reason" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Reason') }}</label>
            <select id="reason" name="reason" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">
                @foreach ($reasonFilters as $value => $label)
                    <option value="{{ $value }}" @selected((string) $reason === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="type" class="block text-xs font-medium text-forest-800 dark:text-mint-100">{{ __('Type') }}</label>
            <select id="type" name="type" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3.5 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">
                @foreach ($typeFilters as $value => $label)
                    <option value="{{ $value }}" @selected((string) $type === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <x-button type="submit" variant="secondary" class="w-full lg:w-auto">{{ __('Filter') }}</x-button>
    </form>

    @if ($reports->isEmpty())
        <x-alert type="warning" class="text-center">
            {{ __('No reports match your filters.') }}
        </x-alert>
    @else
        <div class="brand-panel overflow-hidden border border-white/70 bg-white/65 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[980px] text-left text-sm">
                    <thead class="border-b border-sage-200 bg-sage-100/70 text-xs font-semibold uppercase tracking-widest text-forest-700 dark:border-white/10 dark:bg-forest-900/60 dark:text-mint-200">
                        <tr>
                            <th scope="col" class="px-5 py-4">{{ __('Type') }}</th>
                            <th scope="col" class="px-5 py-4">{{ __('Item or seller') }}</th>
                            <th scope="col" class="px-5 py-4">{{ __('Reason') }}</th>
                            <th scope="col" class="px-5 py-4">{{ __('Reporter') }}</th>
                            <th scope="col" class="px-5 py-4">{{ __('Status') }}</th>
                            <th scope="col" class="px-5 py-4">{{ __('Outcome') }}</th>
                            <th scope="col" class="px-5 py-4">{{ __('Submitted') }}</th>
                            <th scope="col" class="px-5 py-4">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-sage-200 dark:divide-white/10">
                        @foreach ($reports as $report)
                            <tr class="transition hover:bg-cream-50/70 dark:hover:bg-forest-900/40">
                                <td class="px-5 py-4 text-forest-800 dark:text-mint-100">{{ __($report->targetTypeLabel()) }}</td>
                                <td class="px-5 py-4">
                                    <a href="{{ route('admin.reports.show', $report) }}" class="font-medium text-forest-900 hover:underline focus-ring dark:text-white">{{ $report->targetTitle() }}</a>
                                </td>
                                <td class="px-5 py-4 text-forest-700 dark:text-mint-100/80">{{ __($report->reasonLabel()) }}</td>
                                <td class="px-5 py-4 text-forest-700 dark:text-mint-100/80">{{ $report->reporter?->name ?? '—' }}</td>
                                <td class="px-5 py-4">
                                    <x-badge :tone="$report->statusTone()">{{ __($report->statusLabel()) }}</x-badge>
                                </td>
                                <td class="px-5 py-4">
                                    @if ($report->resolution)
                                        <x-badge :tone="$report->resolutionTone()">{{ __($report->resolutionLabel()) }}</x-badge>
                                    @else
                                        <span class="text-sage-700 dark:text-mint-100/70">—</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-sage-700 dark:text-mint-100/70">{{ $report->created_at?->format('Y-m-d H:i') }}</td>
                                <td class="px-5 py-4">
                                    <a href="{{ route('admin.reports.show', $report) }}" class="rounded-full px-2 py-1 text-sm font-medium text-forest-700 hover:bg-sage-100 hover:underline focus-ring dark:text-mint-100 dark:hover:bg-forest-800">{{ __('Review') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-6 rounded-[1.5rem] border border-white/70 bg-white/60 p-4 shadow-soft backdrop-blur-xl dark:border-white/10 dark:bg-forest-950/60 sm:p-5">
            {{ $reports->links() }}
        </div>
    @endif
@endsection
