<?php

namespace App\Notifications;

use App\Models\Offer;

final class OfferSubmittedNotification extends MarketplaceNotification
{
    public function __construct(Offer $offer)
    {
        parent::__construct(
            type: 'offer_submitted',
            translationKey: 'New offer :amount for :item.',
            params: ['amount' => $offer->formattedAmount(), 'item' => $offer->product?->title],
            url: route('offers.show', $offer),
        );
    }
}
