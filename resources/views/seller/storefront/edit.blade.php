@extends('layouts.marketplace')

@section('title', __('Business storefront').' - '.config('app.name'))

@section('content')
    <x-page-heading
        :eyebrow="__('Seller workspace')"
        :title="__('Business storefront')"
        :description="__('Manage your business details and submit verification evidence for manual review.')"
    />

    <x-account-tabs active="storefront" />

    @if (session('status'))
        <x-alert class="mb-6">{{ session('status') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert type="error" class="mb-6">
            <p class="font-semibold">{{ __('Please correct the highlighted fields.') }}</p>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
        <section class="brand-panel border border-white/70 bg-white/65 p-6 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Storefront details') }}</p>
                    <h2 class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ __('Business information') }}</h2>
                    <p class="mt-2 text-sm text-sage-700 dark:text-mint-100/70">{{ __('This information is saved separately from verification status.') }}</p>
                </div>
                @if ($storefront?->isLogoServableForSeller(auth()->id()))
                    <img src="{{ route('seller.storefront.logo.show') }}" alt="{{ __('Storefront logo') }}" class="size-20 rounded-2xl border border-white/70 object-cover shadow-sm dark:border-white/10">
                @endif
            </div>

            <form method="POST" action="{{ route('seller.storefront.update') }}" enctype="multipart/form-data" class="mt-6 grid gap-5">
                @csrf
                @method('PUT')

                <div>
                    <label for="business_name" class="block text-sm font-medium text-forest-800 dark:text-mint-100">{{ __('Business name') }}</label>
                    <input id="business_name" name="business_name" type="text" maxlength="255" required value="{{ old('business_name', $storefront?->business_name) }}" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">
                    @error('business_name')
                        <p class="mt-2 text-sm text-blush-700 dark:text-blush-200">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="city_region" class="block text-sm font-medium text-forest-800 dark:text-mint-100">{{ __('City/region') }}</label>
                    <input id="city_region" name="city_region" type="text" maxlength="255" required value="{{ old('city_region', $storefront?->city_region) }}" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">
                    @error('city_region')
                        <p class="mt-2 text-sm text-blush-700 dark:text-blush-200">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="description" class="block text-sm font-medium text-forest-800 dark:text-mint-100">{{ __('Description') }} <span class="text-sage-600 dark:text-mint-100/60">({{ __('optional') }})</span></label>
                    <textarea id="description" name="description" rows="5" maxlength="2000" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3 text-base text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15">{{ old('description', $storefront?->description) }}</textarea>
                    @error('description')
                        <p class="mt-2 text-sm text-blush-700 dark:text-blush-200">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="logo" class="block text-sm font-medium text-forest-800 dark:text-mint-100">{{ __('Logo') }} <span class="text-sage-600 dark:text-mint-100/60">({{ __('optional') }})</span></label>
                    <input id="logo" name="logo" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3 text-sm text-forest-900 file:mr-4 file:rounded-full file:border-0 file:bg-forest-800 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white dark:border-white/15 dark:bg-white/5 dark:text-white dark:file:bg-mint-200 dark:file:text-forest-950">
                    <p class="mt-2 text-xs text-sage-700 dark:text-mint-100/70">{{ __('JPEG, PNG, or WebP. Maximum 2 MB. Logos are stored privately.') }}</p>
                    @error('logo')
                        <p class="mt-2 text-sm text-blush-700 dark:text-blush-200">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end">
                    <x-button type="submit">{{ __('Save storefront') }}</x-button>
                </div>
            </form>
        </section>

        <section class="brand-panel border border-white/70 bg-white/65 p-6 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
            @php
                $status = $verification?->status ?? \App\Models\SellerVerification::STATUS_UNVERIFIED;
                $statusTone = match ($status) {
                    \App\Models\SellerVerification::STATUS_PENDING => 'cream',
                    \App\Models\SellerVerification::STATUS_VERIFIED => 'mint',
                    \App\Models\SellerVerification::STATUS_REJECTED, \App\Models\SellerVerification::STATUS_SUSPENDED => 'blush',
                    default => 'sage',
                };
                $statusLabel = match ($status) {
                    \App\Models\SellerVerification::STATUS_PENDING => __('Pending review'),
                    \App\Models\SellerVerification::STATUS_VERIFIED => __('Verified business'),
                    \App\Models\SellerVerification::STATUS_REJECTED => __('Rejected'),
                    \App\Models\SellerVerification::STATUS_SUSPENDED => __('Suspended'),
                    default => __('Unverified'),
                };
            @endphp

            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Verification') }}</p>
                    <h2 class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ __('Business verification') }}</h2>
                    <p class="mt-2 text-sm text-sage-700 dark:text-mint-100/70">{{ __('Submit business registration, licence, or alternative evidence for manual admin review.') }}</p>
                </div>
                <x-badge :tone="$statusTone">{{ $statusLabel }}</x-badge>
            </div>

            @if ($verification?->rejection_reason && $verification->status === \App\Models\SellerVerification::STATUS_REJECTED)
                <x-alert type="error" class="mt-5">
                    <p class="font-semibold">{{ __('Rejection reason') }}</p>
                    <p class="mt-1 whitespace-pre-line">{{ $verification->rejection_reason }}</p>
                </x-alert>
            @endif

            @if ($status === \App\Models\SellerVerification::STATUS_PENDING)
                <x-alert class="mt-5">{{ __('Your application is pending review. You cannot submit another application until it is reviewed.') }}</x-alert>
            @elseif ($status === \App\Models\SellerVerification::STATUS_VERIFIED)
                <x-alert class="mt-5">{{ __('Your business is verified. No further submission is needed.') }}</x-alert>
            @elseif ($status === \App\Models\SellerVerification::STATUS_SUSPENDED)
                <x-alert type="error" class="mt-5">{{ __('Your verification is suspended. New submissions are disabled in Phase 2.') }}</x-alert>
            @endif

            <form method="POST" action="{{ route('seller.storefront.verification.submit') }}" enctype="multipart/form-data" class="mt-6 grid gap-5">
                @csrf

                <div>
                    <p class="text-sm font-medium text-forest-800 dark:text-mint-100">{{ __('Evidence documents') }}</p>
                    <p class="mt-1 text-xs text-sage-700 dark:text-mint-100/70">{{ __('Upload 1 to 5 files. Accepted: PDF, JPEG, JPG, PNG, WebP. Max 5 MB each. Documents are stored privately.') }}</p>
                </div>

                <div id="verification-documents" class="grid gap-4">
                    @for ($i = 0; $i < max(1, count(old('document_types', [\App\Models\SellerVerificationDocument::TYPE_BUSINESS_REGISTRATION_CERTIFICATE]))); $i++)
                        <div class="rounded-2xl border border-sage-200 bg-white/70 p-4 dark:border-white/10 dark:bg-forest-900/40">
                            <label class="block text-sm font-medium text-forest-800 dark:text-mint-100" for="document_types_{{ $i }}">{{ __('Document type') }}</label>
                            <select id="document_types_{{ $i }}" name="document_types[]" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3 text-sm text-forest-900 shadow-sm focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:focus:border-mint-300 dark:focus:ring-mint-300/15" @disabled(! $canSubmitVerification)>
                                @foreach ($documentTypes as $value => $label)
                                    <option value="{{ $value }}" @selected(old('document_types.'.$i, \App\Models\SellerVerificationDocument::TYPE_BUSINESS_REGISTRATION_CERTIFICATE) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>

                            <label class="mt-4 block text-sm font-medium text-forest-800 dark:text-mint-100" for="documents_{{ $i }}">{{ __('Document file') }}</label>
                            <input id="documents_{{ $i }}" name="documents[]" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" class="mt-2 block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3 text-sm text-forest-900 file:mr-4 file:rounded-full file:border-0 file:bg-forest-800 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white dark:border-white/15 dark:bg-white/5 dark:text-white dark:file:bg-mint-200 dark:file:text-forest-950" @disabled(! $canSubmitVerification)>
                        </div>
                    @endfor
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-sage-700 dark:text-mint-100/70">{{ __('Small or unregistered businesses may submit alternative evidence for manual review.') }}</p>
                    <x-button type="submit" :disabled="! $canSubmitVerification">
                        {{ $status === \App\Models\SellerVerification::STATUS_REJECTED ? __('Resubmit verification') : __('Submit verification') }}
                    </x-button>
                </div>
            </form>
        </section>
    </div>

    <section class="mt-6 brand-panel border border-white/70 bg-white/65 p-6 backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-8">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('History') }}</p>
                <h2 class="mt-2 text-2xl font-semibold text-forest-900 dark:text-white">{{ __('Submission history') }}</h2>
            </div>
        </div>

        @if ($submissions->isEmpty())
            <p class="mt-4 text-sm text-sage-700 dark:text-mint-100/70">{{ __('No verification submissions yet.') }}</p>
        @else
            <div class="mt-5 space-y-4">
                @foreach ($submissions as $submission)
                    @php
                        $submissionLabel = match ($submission->status) {
                            \App\Models\SellerVerificationSubmission::STATUS_PENDING => __('Pending review'),
                            \App\Models\SellerVerificationSubmission::STATUS_VERIFIED => __('Verified'),
                            \App\Models\SellerVerificationSubmission::STATUS_REJECTED => __('Rejected'),
                            default => ucfirst((string) $submission->status),
                        };
                        $submissionTone = match ($submission->status) {
                            \App\Models\SellerVerificationSubmission::STATUS_VERIFIED => 'mint',
                            \App\Models\SellerVerificationSubmission::STATUS_REJECTED => 'blush',
                            default => 'cream',
                        };
                    @endphp
                    <article class="rounded-2xl border border-sage-200 bg-white/70 p-5 dark:border-white/10 dark:bg-forest-900/40">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-forest-900 dark:text-white">{{ __('Submitted') }} {{ $submission->submitted_at?->format('Y-m-d H:i') }}</p>
                                @if ($submission->reviewed_at)
                                    <p class="mt-1 text-xs text-sage-700 dark:text-mint-100/70">{{ __('Reviewed') }} {{ $submission->reviewed_at?->format('Y-m-d H:i') }}</p>
                                @endif
                            </div>
                            <x-badge :tone="$submissionTone">{{ $submissionLabel }}</x-badge>
                        </div>

                        @if ($submission->rejection_reason)
                            <div class="mt-4 rounded-xl bg-blush-50 p-4 text-sm text-blush-800 dark:bg-blush-900/20 dark:text-blush-100">
                                <p class="font-semibold">{{ __('Rejection reason') }}</p>
                                <p class="mt-1 whitespace-pre-line">{{ $submission->rejection_reason }}</p>
                            </div>
                        @endif

                        <div class="mt-4">
                            <p class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Documents') }}</p>
                            <ul class="mt-2 space-y-2">
                                @foreach ($submission->documents as $document)
                                    <li class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sage-200 px-4 py-3 text-sm dark:border-white/10">
                                        <div>
                                            <p class="font-medium text-forest-900 dark:text-white">{{ \App\Models\SellerVerificationDocument::typeLabel($document->document_type) }}</p>
                                            <p class="text-xs text-sage-700 dark:text-mint-100/70">{{ $document->original_name }}</p>
                                        </div>
                                        <a href="{{ route('seller.storefront.verification.documents.show', $document) }}" class="rounded-full px-3 py-1.5 text-sm font-medium text-forest-700 hover:bg-sage-100 hover:underline focus-ring dark:text-mint-100 dark:hover:bg-forest-800">{{ __('View document') }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
@endsection
