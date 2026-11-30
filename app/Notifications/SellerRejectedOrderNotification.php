<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\OrderItem;

final class SellerRejectedOrderNotification extends MarketplaceNotification
{
    public function __construct(Order $order, OrderItem $item)
    {
        parent::__construct(
            type: 'order_rejected',
            translationKey: 'Seller rejected item :item in order :order.',
            params: ['item' => $item->product_title, 'order' => $order->order_number],
            url: route('orders.show', $order),
        );
    }
}
