<?php

namespace App\Policies;

use App\Models\Offer;
use App\Models\User;

class OfferPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Offer $offer): bool
    {
        return $offer->isParticipant($user);
    }

    public function accept(User $user, Offer $offer): bool
    {
        return $offer->canBeAcceptedBy($user);
    }

    public function reject(User $user, Offer $offer): bool
    {
        return $offer->canBeRejectedBy($user);
    }

    public function counter(User $user, Offer $offer): bool
    {
        return $offer->canBeCounteredBy($user);
    }

    public function withdraw(User $user, Offer $offer): bool
    {
        return $offer->canBeWithdrawnBy($user);
    }
}
