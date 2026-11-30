<?php

namespace App\Http\Controllers;

use App\Http\Requests\CounterOfferRequest;
use App\Http\Requests\StoreOfferRequest;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OfferAcceptedNotification;
use App\Notifications\OfferCounteredNotification;
use App\Notifications\OfferRejectedNotification;
use App\Notifications\OfferSubmittedNotification;
use App\Notifications\OfferWithdrawnNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OfferController extends Controller
{
    public function create(Request $request, Product $product): View|RedirectResponse
    {
        Offer::releaseExpiredHolds();

        $product = Product::query()->publiclyVisible()->whereKey($product->id)->firstOrFail();
        /** @var User $user */
        $user = $request->user();

        if ($product->isOwnedBy($user)) {
            abort(403, __('You cannot make an offer on your own listing.'));
        }

        if (! $this->canOffer($user, $product)) {
            return redirect()->route('products.show', $product->slug)
                ->with('error', __('This item is no longer available for a new offer.'));
        }

        return view('offers.create', ['product' => $product]);
    }

    public function store(StoreOfferRequest $request, Product $product): RedirectResponse
    {
        Offer::releaseExpiredHolds();

        /** @var User $user */
        $user = $request->user();
        $amountMinor = $request->amountMinor();
        $message = $request->input('message');

        $offer = DB::transaction(function () use ($user, $product, $amountMinor, $message): Offer {
            $lockedProduct = Product::query()
                ->availableForPurchase()
                ->whereKey($product->id)
                ->lockForUpdate()
                ->first();

            if ($lockedProduct === null || $this->hasActiveChain($user, $lockedProduct)) {
                abort(409, __('This item is no longer available for a new offer.'));
            }

            if ($amountMinor >= (int) $lockedProduct->price_minor) {
                abort(409, __('Your offer must be lower than the listed price.'));
            }

            return Offer::create([
                'buyer_id' => $user->id,
                'seller_id' => $lockedProduct->seller_id,
                'product_id' => $lockedProduct->id,
                'author_id' => $user->id,
                'recipient_id' => $lockedProduct->seller_id,
                'amount_minor' => $amountMinor,
                'message' => is_string($message) && trim($message) !== '' ? $message : null,
                'status' => Offer::STATUS_PENDING,
                'expires_at' => now()->addDays(Offer::NEGOTIATION_DAYS),
            ]);
        }, attempts: 3);

        $offer->seller?->notify(new OfferSubmittedNotification($offer->loadMissing('product')));

        return redirect()->route('offers.show', $offer)
            ->with('status', __('Your offer was sent to the seller.'));
    }

    public function index(Request $request): View
    {
        Offer::releaseExpiredHolds();

        /** @var User $user */
        $user = $request->user();

        $offers = Offer::query()
            ->forParticipant($user)
            ->with(['product', 'buyer', 'seller', 'author', 'recipient'])
            ->latest()
            ->orderByDesc('id')
            ->paginate(15);

        return view('offers.index', ['offers' => $offers]);
    }

    public function show(Request $request, Offer $offer): View
    {
        Offer::releaseExpiredHolds();
        $offer->refresh();

        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('view', $offer), 404);

        $offer->loadMissing(['product', 'buyer', 'seller', 'author', 'recipient', 'parentOffer', 'acceptedOrder']);

        return view('offers.show', [
            'offer' => $offer,
            'canAccept' => $user->can('accept', $offer),
            'canReject' => $user->can('reject', $offer),
            'canCounter' => $user->can('counter', $offer),
            'canWithdraw' => $user->can('withdraw', $offer),
            'canCheckout' => $offer->isCheckoutReadyFor($user)
                && $offer->product !== null
                && $offer->product->reservation_token === $offer->checkout_hold_token,
        ]);
    }

    public function accept(Request $request, Offer $offer): RedirectResponse
    {
        Offer::releaseExpiredHolds();
        $offer->refresh();

        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('accept', $offer), 403, __('You cannot accept this offer.'));

        $offer = DB::transaction(function () use ($user, $offer): Offer {
            $lockedOffer = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            abort_unless($lockedOffer->canBeAcceptedBy($user), 409, __('This offer is no longer available.'));

            $product = Product::query()
                ->availableForPurchase()
                ->whereKey($lockedOffer->product_id)
                ->lockForUpdate()
                ->first();

            if ($product === null) {
                abort(409, __('This item is no longer available.'));
            }

            $holdToken = Offer::newCheckoutHoldToken();
            $reserved = Product::query()
                ->availableForPurchase()
                ->whereKey($product->id)
                ->where('title', $product->title)
                ->where('price_minor', $product->price_minor)
                ->update(['reservation_token' => $holdToken]);

            if ($reserved !== 1) {
                abort(409, __('This item is no longer available or its details changed.'));
            }

            $lockedOffer->forceFill([
                'status' => Offer::STATUS_ACCEPTED,
                'checkout_hold_token' => $holdToken,
                'accepted_at' => now(),
                'expires_at' => now()->addMinutes(Offer::HOLD_MINUTES),
            ])->save();

            Offer::query()
                ->where('product_id', $product->id)
                ->whereKeyNot($lockedOffer->id)
                ->whereIn('status', [Offer::STATUS_PENDING, Offer::STATUS_AWAITING_BUYER])
                ->update(['status' => Offer::STATUS_CLOSED]);

            return $lockedOffer;
        }, attempts: 3);

        $offer->author?->notify(new OfferAcceptedNotification($offer->loadMissing('product')));

        return redirect()->route('offers.show', $offer)
            ->with('status', __('Offer accepted. The buyer now has 30 minutes to check out.'));
    }

    public function reject(Request $request, Offer $offer): RedirectResponse
    {
        Offer::releaseExpiredHolds();
        $offer->refresh();

        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('reject', $offer), 403, __('You cannot reject this offer.'));

        $offer = DB::transaction(function () use ($user, $offer): Offer {
            $lockedOffer = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            abort_unless($lockedOffer->canBeRejectedBy($user), 409, __('This offer is no longer available.'));

            $lockedOffer->forceFill(['status' => Offer::STATUS_REJECTED])->save();

            return $lockedOffer;
        }, attempts: 3);

        $offer->author?->notify(new OfferRejectedNotification($offer->loadMissing('product')));

        return redirect()->route('offers.show', $offer)->with('status', __('The offer was rejected.'));
    }

    public function counter(CounterOfferRequest $request, Offer $offer): RedirectResponse
    {
        Offer::releaseExpiredHolds();
        $offer->refresh();

        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('counter', $offer), 403, __('You cannot counter this offer.'));

        $counter = DB::transaction(function () use ($request, $user, $offer): Offer {
            $lockedOffer = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            abort_unless($lockedOffer->canBeCounteredBy($user), 409, __('This offer is no longer available.'));

            $product = Product::query()
                ->availableForPurchase()
                ->whereKey($lockedOffer->product_id)
                ->lockForUpdate()
                ->first();

            if ($product === null) {
                abort(409, __('This item is no longer available.'));
            }

            $amountMinor = $request->amountMinor();
            $this->assertValidCounterAmount($lockedOffer, $product, $user, $amountMinor);

            $lockedOffer->forceFill(['status' => Offer::STATUS_COUNTERED])->save();

            $isSeller = (int) $user->id === (int) $lockedOffer->seller_id;
            $message = $request->input('message');

            return Offer::create([
                'buyer_id' => $lockedOffer->buyer_id,
                'seller_id' => $lockedOffer->seller_id,
                'product_id' => $product->id,
                'parent_offer_id' => $lockedOffer->id,
                'author_id' => $user->id,
                'recipient_id' => $isSeller ? $lockedOffer->buyer_id : $lockedOffer->seller_id,
                'amount_minor' => $amountMinor,
                'message' => is_string($message) && trim($message) !== '' ? $message : null,
                'status' => $isSeller ? Offer::STATUS_AWAITING_BUYER : Offer::STATUS_PENDING,
                'expires_at' => now()->addDays(Offer::NEGOTIATION_DAYS),
            ]);
        }, attempts: 3);

        $counter->recipient?->notify(new OfferCounteredNotification($counter->loadMissing('product')));

        return redirect()->route('offers.show', $counter)
            ->with('status', __('Your counter offer was sent.'));
    }

    public function withdraw(Request $request, Offer $offer): RedirectResponse
    {
        Offer::releaseExpiredHolds();
        $offer->refresh();

        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('withdraw', $offer), 403, __('You cannot withdraw this offer.'));

        $offer = DB::transaction(function () use ($user, $offer): Offer {
            $lockedOffer = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            abort_unless($lockedOffer->canBeWithdrawnBy($user), 409, __('This offer is no longer available.'));

            $lockedOffer->forceFill(['status' => Offer::STATUS_WITHDRAWN])->save();

            return $lockedOffer;
        }, attempts: 3);

        $offer->recipient?->notify(new OfferWithdrawnNotification($offer->loadMissing('product')));

        return redirect()->route('offers.show', $offer)->with('status', __('The offer was withdrawn.'));
    }

    private function canOffer(User $user, Product $product): bool
    {
        if (! Product::query()->availableForPurchase()->whereKey($product->id)->exists()) {
            return false;
        }

        return ! $this->hasActiveChain($user, $product);
    }

    private function hasActiveChain(User $user, Product $product): bool
    {
        return Offer::hasActiveChain($user, $product);
    }

    private function assertValidCounterAmount(Offer $offer, Product $product, User $user, int $amountMinor): void
    {
        if ((int) $user->id === (int) $offer->seller_id) {
            abort_if($amountMinor <= (int) $offer->amount_minor, 409, __("Your counter must be higher than the buyer's offer."));
            abort_if($amountMinor > (int) $product->price_minor, 409, __('Your counter cannot exceed the listed price.'));

            return;
        }

        abort_if($amountMinor <= 0 || $amountMinor >= (int) $product->price_minor, 409, __('Your counter must be lower than the listed price.'));
    }
}
