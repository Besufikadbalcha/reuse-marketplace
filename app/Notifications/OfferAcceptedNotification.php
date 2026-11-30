<?php

namespace App\Notifications;

use App\Models\Offer;

final class OfferAcceptedNotification extends MarketplaceNotification
{
    public function __construct(Offer $offer)
    {
        parent::__construct(
            type: 'offer_accepted',
            translationKey: ':name accepted your offer for :item.',
            params: ['name' => $offer->recipient?->name, 'item' => $offer->product?->title],
            url: route('offers.show', $offer),
        );
    }
}
