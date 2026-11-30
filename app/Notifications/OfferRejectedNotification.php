<?php

namespace App\Notifications;

use App\Models\Offer;

final class OfferRejectedNotification extends MarketplaceNotification
{
    public function __construct(Offer $offer)
    {
        parent::__construct(
            type: 'offer_rejected',
            translationKey: ':name rejected your offer for :item.',
            params: ['name' => $offer->recipient?->name, 'item' => $offer->product?->title],
            url: route('offers.show', $offer),
        );
    }
}
