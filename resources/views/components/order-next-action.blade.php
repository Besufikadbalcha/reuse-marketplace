@props(['item', 'audience' => 'buyer'])

@php
    $status = $item->fulfillmentStatus();
    $messages = $audience === 'seller' ? [
        \App\Models\OrderItem::FULFILLMENT_PENDING => __('Confirm or reject this order.'),
        \App\Models\OrderItem::FULFILLMENT_CONFIRMED => __('Arrange pickup or delivery, then mark the handover step.'),
        \App\Models\OrderItem::FULFILLMENT_READY_FOR_PICKUP => __('Hand over the item, collect cash, then record cash received.'),
        \App\Models\OrderItem::FULFILLMENT_OUT_FOR_DELIVERY => __('Deliver the item, collect cash, then record cash received.'),
        \App\Models\OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION => __('Cash has been recorded. Wait for the buyer to confirm receipt.'),
        \App\Models\OrderItem::FULFILLMENT_COMPLETED => __('Completed. No further action needed.'),
        \App\Models\OrderItem::FULFILLMENT_DISPUTED => __('This item is disputed. Admin review is required before completion.'),
        \App\Models\OrderItem::FULFILLMENT_REJECTED => __('You rejected this item. No further action needed.'),
    ] : [
        \App\Models\OrderItem::FULFILLMENT_PENDING => __('Waiting for the seller to confirm or reject this order.'),
        \App\Models\OrderItem::FULFILLMENT_CONFIRMED => __('The seller is arranging pickup or delivery. Do not pay yet.'),
        \App\Models\OrderItem::FULFILLMENT_READY_FOR_PICKUP => __('Collect the item from the seller and pay cash when you collect it.'),
        \App\Models\OrderItem::FULFILLMENT_OUT_FOR_DELIVERY => __('Wait for the delivery, then pay cash when the item arrives.'),
        \App\Models\OrderItem::FULFILLMENT_AWAITING_BUYER_CONFIRMATION => __('Cash has been recorded. Confirm receipt only after you have the item.'),
        \App\Models\OrderItem::FULFILLMENT_COMPLETED => __('Completed. No further action needed.'),
        \App\Models\OrderItem::FULFILLMENT_DISPUTED => __('Problem reported. An admin will review it. Do not confirm receipt.'),
        \App\Models\OrderItem::FULFILLMENT_REJECTED => __('The seller did not accept this item. You can browse other listings.'),
    ];
    $message = $messages[$status] ?? __('No action is needed right now.');
@endphp

<p {{ $attributes->merge(['class' => 'mt-3 rounded-xl border border-sage-200 bg-white/60 px-3 py-2.5 text-sm text-forest-700 dark:border-white/10 dark:bg-forest-900/30 dark:text-sage-200']) }} aria-live="polite">
    <span class="font-semibold text-forest-900 dark:text-white">{{ __('Next step:') }}</span>
    {{ $message }}
</p>
