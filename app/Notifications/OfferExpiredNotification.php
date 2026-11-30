<?php

namespace App\Notifications;

use App\Models\Offer;

final class OfferExpiredNotification extends MarketplaceNotification
{
    public function __construct(Offer $offer)
    {
        parent::__construct(
            type: 'offer_expired',
            translationKey: 'Your offer for :item expired.',
            params: ['item' => $offer->product?->title],
            url: route('offers.show', $offer),
        );
    }
}
