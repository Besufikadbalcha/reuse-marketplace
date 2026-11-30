<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\OrderItem;

final class OrderDisputeResolvedNotification extends MarketplaceNotification
{
    public function __construct(Order $order, OrderItem $item, string $audience)
    {
        parent::__construct(
            type: 'dispute_resolved',
            translationKey: 'Dispute for item :item in order :order was resolved.',
            params: ['item' => $item->product_title, 'order' => $order->order_number],
            url: $audience === 'seller' ? route('seller.orders.show', $order) : route('orders.show', $order),
        );
    }
}
