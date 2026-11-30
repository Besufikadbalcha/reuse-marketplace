@extends('layouts.marketplace')

@section('title', __('Conversation with :name', ['name' => $otherParticipant?->name ?? __('Member')]).' - '.config('app.name'))

@section('content')
    <div class="mb-6">
        <x-button as="a" href="{{ route('conversations.index') }}" variant="ghost" class="-ml-3">
            <span aria-hidden="true">&larr;</span>
            {{ __('Back to messages') }}
        </x-button>
    </div>

    @if (session('status'))
        <x-alert class="mb-6">{{ __(session('status')) }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert type="error" class="mb-6">{{ $errors->first() }}</x-alert>
    @endif

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="grid content-start rounded-[1.75rem] border border-white/70 bg-white/65 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-sage-200 p-6 dark:border-white/10 sm:p-8">
                <x-page-heading
                    class="mb-0"
                    :eyebrow="__('Conversation')"
                    :title="__('Conversation with :name', ['name' => $otherParticipant?->name ?? __('Member')])"
                    :description="$conversation->product?->title"
                />

                @if ($conversation->product)
                    <div class="flex flex-wrap items-center gap-3">
                        <x-badge :tone="$productAvailable ? 'mint' : 'cream'">
                            {{ $productAvailable ? __('Available') : __('Unavailable') }}
                        </x-badge>
                        <x-button as="a" href="{{ route('products.show', $conversation->product->slug) }}" variant="secondary" compact>
                            {{ __('View listing') }}
                        </x-button>
                    </div>
                @endif
            </div>

            <div class="grid gap-4 p-6 sm:p-8">
                @if ($messages->isEmpty())
                    <x-alert type="warning" class="text-center">{{ __('No messages yet') }}</x-alert>
                @else
                    @foreach ($messages as $message)
                        @php($isOwnMessage = (int) $message->sender_id === (int) auth()->id())

                        <article
                            data-message-id="{{ $message->id }}"
                            @class([
                                'flex',
                                'justify-end' => $isOwnMessage,
                                'justify-start' => ! $isOwnMessage,
                            ])
                        >
                            <div @class([
                                'max-w-[85%] rounded-2xl border px-4 py-3 shadow-sm sm:max-w-[70%]',
                                'border-forest-700 bg-forest-800 text-white dark:border-mint-300 dark:bg-mint-200 dark:text-forest-950' => $isOwnMessage,
                                'border-white/70 bg-cream-50/90 text-forest-900 dark:border-white/10 dark:bg-forest-900/70 dark:text-mint-100' => ! $isOwnMessage,
                            ])>
                                <p class="mb-1 text-xs font-semibold opacity-75">{{ $message->sender?->name ?? __('Member') }}</p>

                                @if ($message->hasAttachment())
                                    <a href="{{ $message->attachmentUrl() }}" target="_blank" rel="noopener noreferrer" class="block overflow-hidden rounded-xl border border-white/30 focus-ring">
                                        <img
                                            src="{{ $message->attachmentUrl() }}"
                                            alt="{{ __('Image sent by :sender', ['sender' => $message->sender?->name ?? __('Member')]) }}"
                                            loading="lazy"
                                            class="max-h-80 w-full object-contain"
                                        >
                                    </a>
                                @endif

                                @if ($message->body)
                                    <p class="mt-2 whitespace-pre-line break-words text-sm leading-relaxed">{{ $message->body }}</p>
                                @endif

                                <p class="mt-2 text-right text-[0.7rem] opacity-60">{{ $message->created_at?->format('Y-m-d H:i') }}</p>
                            </div>
                        </article>
                    @endforeach

                    <div class="mt-4 flex justify-center">
                        {{ $messages->links() }}
                    </div>
                @endif
            </div>

            <form
                method="POST"
                action="{{ route('messages.store', $conversation) }}"
                enctype="multipart/form-data"
                class="grid gap-4 border-t border-sage-200 p-6 dark:border-white/10 sm:p-8"
                data-message-form
            >
                @csrf

                <label for="body" class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Your message') }}</label>
                <textarea
                    id="body"
                    name="body"
                    rows="4"
                    maxlength="2000"
                    placeholder="{{ __('Write a message or attach an image...') }}"
                    class="block w-full rounded-2xl border border-sage-200 bg-white/85 px-4 py-3 text-sm text-forest-900 shadow-sm placeholder:text-sage-500 focus:border-forest-600 focus:ring-4 focus:ring-forest-600/15 dark:border-white/15 dark:bg-white/5 dark:text-white dark:placeholder:text-sage-400 dark:focus:border-mint-300 {{ $errors->has('body') ? 'border-red-400' : '' }}"
                >{{ old('body') }}</textarea>
                @error('body')
                    <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                @enderror

                <div class="flex flex-wrap items-center gap-3">
                    <label for="attachment" class="text-sm font-medium text-forest-800 dark:text-mint-100">{{ __('Attach an image') }}</label>
                    <input
                        id="attachment"
                        name="attachment"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="block w-full text-sm text-forest-700 file:mr-3 file:rounded-full file:border-0 file:bg-forest-800 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-forest-700 dark:text-mint-100 dark:file:bg-mint-200 dark:file:text-forest-950"
                        data-message-attachment
                    >
                    @error('attachment')
                        <p class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror

                    <img data-message-preview alt="" class="hidden max-h-40 rounded-xl border border-white/70 object-contain dark:border-white/10">
                    <button type="button" data-message-remove-preview class="hidden text-xs font-semibold text-forest-700 underline dark:text-mint-200">{{ __('Remove image') }}</button>
                </div>

                <div>
                    <x-button type="submit" data-message-submit>{{ __('Send message') }}</x-button>
                </div>
            </form>
        </section>

        <aside class="grid content-start gap-5 rounded-[1.75rem] border border-white/70 bg-white/60 p-6 shadow-soft backdrop-blur-2xl dark:border-white/10 dark:bg-forest-950/70 sm:p-7">
            <h2 class="text-xs font-semibold uppercase tracking-widest text-forest-600 dark:text-mint-300">{{ __('Conversation details') }}</h2>

            @if ($conversation->product)
                <div class="grid gap-3 text-sm">
                    @if ($conversation->product->images->isNotEmpty())
                        <img
                            src="{{ $conversation->product->images->first()->url() }}"
                            alt=""
                            loading="lazy"
                            class="aspect-[4/3] w-full rounded-2xl border border-white/70 object-cover dark:border-white/10"
                        >
                    @endif

                    <div><span class="text-sage-700 dark:text-mint-100/70">{{ __('Listing') }}</span><p class="mt-1 font-semibold text-forest-900 dark:text-white">{{ $conversation->product->title }}</p></div>
                    <div><span class="text-sage-700 dark:text-mint-100/70">{{ __('Price') }}</span><p class="mt-1 font-semibold text-forest-900 dark:text-white">{{ $conversation->product->formattedPrice() }}</p></div>
                </div>
            @endif

            @if ($conversation->order)
                <p class="border-t border-sage-200 pt-4 text-sm text-forest-700 dark:border-white/10 dark:text-mint-100/80">{{ __('Linked to order :number', ['number' => $conversation->order->order_number]) }}</p>
            @endif

            <p class="border-t border-sage-200 pt-4 text-xs text-sage-700 dark:border-white/10 dark:text-mint-100/70">{{ __('Keep payments on the marketplace and never share sensitive payment details in messages.') }}</p>
        </aside>
    </div>

    <script>
        document.querySelectorAll('[data-message-form]').forEach((form) => {
            const input = form.querySelector('[data-message-attachment]');
            const preview = form.querySelector('[data-message-preview]');
            const remove = form.querySelector('[data-message-remove-preview]');
            const submit = form.querySelector('[data-message-submit]');

            if (!input || !preview || !remove || !submit) {
                return;
            }

            let previewUrl = null;

            const clearPreview = () => {
                if (previewUrl !== null) {
                    URL.revokeObjectURL(previewUrl);
                    previewUrl = null;
                }

                preview.src = '';
                preview.classList.add('hidden');
                remove.classList.add('hidden');
            };

            input.addEventListener('change', () => {
                const file = input.files && input.files[0];

                clearPreview();

                if (!file) {
                    return;
                }

                previewUrl = URL.createObjectURL(file);
                preview.src = previewUrl;
                preview.classList.remove('hidden');
                remove.classList.remove('hidden');
                submit.textContent = '{{ __('Send message') }}';
            });

            remove.addEventListener('click', () => {
                input.value = '';
                clearPreview();
            });

            form.addEventListener('submit', () => {
                submit.disabled = true;
                submit.textContent = '{{ __('Sending...') }}';
            });
        });
    </script>
@endsection
