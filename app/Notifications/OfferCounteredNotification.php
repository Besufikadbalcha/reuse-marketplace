<?php

namespace App\Notifications;

use App\Models\Offer;

final class OfferCounteredNotification extends MarketplaceNotification
{
    public function __construct(Offer $offer)
    {
        parent::__construct(
            type: 'offer_countered',
            translationKey: ':name countered your offer for :item.',
            params: ['name' => $offer->author?->name, 'item' => $offer->product?->title],
            url: route('offers.show', $offer),
        );
    }
}
