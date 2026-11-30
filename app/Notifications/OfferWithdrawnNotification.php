<?php

namespace App\Notifications;

use App\Models\Offer;

final class OfferWithdrawnNotification extends MarketplaceNotification
{
    public function __construct(Offer $offer)
    {
        parent::__construct(
            type: 'offer_withdrawn',
            translationKey: ':name withdrew their offer for :item.',
            params: ['name' => $offer->author?->name, 'item' => $offer->product?->title],
            url: route('offers.show', $offer),
        );
    }
}
