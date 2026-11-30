<?php

namespace App\Models;

use App\Notifications\OfferExpiredNotification;
use Database\Factories\OfferFactory;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

#[Fillable([
    'buyer_id',
    'seller_id',
    'product_id',
    'author_id',
    'recipient_id',
    'parent_offer_id',
    'amount_minor',
    'message',
    'status',
    'checkout_hold_token',
    'accepted_order_id',
    'expires_at',
    'accepted_at',
])]
class Offer extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COUNTERED = 'countered';

    public const STATUS_AWAITING_BUYER = 'awaiting_buyer';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CLOSED = 'closed';

    public const NEGOTIATION_DAYS = 7;

    public const HOLD_MINUTES = 30;

    /** @use HasFactory<OfferFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function parentOffer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_offer_id');
    }

    public function childOffers(): HasMany
    {
        return $this->hasMany(self::class, 'parent_offer_id');
    }

    public function acceptedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'accepted_order_id');
    }

    public function isParticipant(?Authenticatable $user): bool
    {
        return $user !== null
            && in_array((int) $user->getAuthIdentifier(), [(int) $this->buyer_id, (int) $this->seller_id], true);
    }

    public function isAuthoredBy(User $user): bool
    {
        return (int) $this->author_id === (int) $user->id;
    }

    public function isReceivedBy(User $user): bool
    {
        return (int) $this->recipient_id === (int) $user->id;
    }

    public function isActionable(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_AWAITING_BUYER], true)
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    public function canBeAcceptedBy(User $user): bool
    {
        return $this->isReceivedBy($user) && $this->isActionable();
    }

    public function canBeRejectedBy(User $user): bool
    {
        return $this->isReceivedBy($user) && $this->isActionable();
    }

    public function canBeCounteredBy(User $user): bool
    {
        return $this->isReceivedBy($user) && $this->isActionable();
    }

    public function canBeWithdrawnBy(User $user): bool
    {
        return $this->isAuthoredBy($user) && $this->isActionable();
    }

    public function isCheckoutReadyFor(User $user): bool
    {
        return (int) $this->buyer_id === (int) $user->id
            && $this->status === self::STATUS_ACCEPTED
            && $this->accepted_order_id === null
            && $this->checkout_hold_token !== null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    public function formattedAmount(): string
    {
        return Product::formatMoney((int) $this->amount_minor);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => __('Waiting for seller'),
            self::STATUS_COUNTERED => __('Countered'),
            self::STATUS_AWAITING_BUYER => __('Waiting for buyer'),
            self::STATUS_ACCEPTED => __('Accepted'),
            self::STATUS_REJECTED => __('Rejected'),
            self::STATUS_WITHDRAWN => __('Withdrawn'),
            self::STATUS_EXPIRED => __('Expired'),
            self::STATUS_CLOSED => __('Closed'),
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public static function hasActiveChain(User $buyer, Product $product): bool
    {
        return static::query()
            ->where('buyer_id', $buyer->id)
            ->where('product_id', $product->id)
            ->where(function (Builder $query): void {
                $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_AWAITING_BUYER])
                    ->orWhere(function (Builder $query): void {
                        $query->where('status', self::STATUS_ACCEPTED)
                            ->whereNull('accepted_order_id');
                    });
            })
            ->exists();
    }

    public static function newCheckoutHoldToken(): string
    {
        do {
            $token = 'OFFER-'.Str::upper(Str::random(12));
        } while (static::query()->where('checkout_hold_token', $token)->exists()
            || Product::query()->where('reservation_token', $token)->exists());

        return $token;
    }

    #[Scope]
    protected function forParticipant(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user): void {
            $query->where('buyer_id', $user->id)->orWhere('seller_id', $user->id);
        });
    }

    public static function releaseExpiredHolds(): void
    {
        if (! Schema::hasTable('offers')) {
            return;
        }

        $notifications = [];

        DB::transaction(function () use (&$notifications): void {
            $expiredOffers = static::query()
                ->where(function (Builder $query): void {
                    $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_AWAITING_BUYER])
                        ->orWhere(function (Builder $query): void {
                            $query->where('status', self::STATUS_ACCEPTED)
                                ->whereNull('accepted_order_id');
                        });
                })
                ->where('expires_at', '<=', now())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($expiredOffers as $offer) {
                $wasAcceptedHold = $offer->status === self::STATUS_ACCEPTED && $offer->checkout_hold_token !== null;
                $recipientId = $wasAcceptedHold ? (int) $offer->buyer_id : (int) $offer->recipient_id;

                if ($wasAcceptedHold) {
                    $product = Product::query()->whereKey($offer->product_id)->lockForUpdate()->first();

                    if ($product !== null && $product->reservation_token === $offer->checkout_hold_token) {
                        Product::query()
                            ->whereKey($product->id)
                            ->where('reservation_token', $offer->checkout_hold_token)
                            ->update(['reservation_token' => null]);
                    }
                }

                $offer->forceFill([
                    'status' => self::STATUS_EXPIRED,
                    'checkout_hold_token' => null,
                    'accepted_at' => null,
                ])->save();

                $notifications[] = ['offer_id' => (int) $offer->id, 'recipient_id' => $recipientId];
            }
        }, attempts: 3);

        foreach ($notifications as $notification) {
            $offer = static::query()->find($notification['offer_id']);
            $recipient = User::query()->find($notification['recipient_id']);

            if ($offer !== null && $recipient !== null) {
                $recipient->notify(new OfferExpiredNotification($offer->loadMissing('product')));
            }
        }
    }
}
