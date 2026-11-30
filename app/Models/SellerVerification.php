<?php

namespace App\Models;

use Database\Factories\SellerVerificationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'seller_id',
    'status',
    'submitted_at',
    'reviewed_at',
    'reviewed_by',
    'rejection_reason',
    'metadata',
])]
class SellerVerification extends Model
{
    public const STATUS_UNVERIFIED = 'unverified';

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUSES = [
        self::STATUS_UNVERIFIED,
        self::STATUS_PENDING,
        self::STATUS_VERIFIED,
        self::STATUS_REJECTED,
        self::STATUS_SUSPENDED,
    ];

    public const SUBMITTABLE_STATUSES = [
        self::STATUS_UNVERIFIED,
        self::STATUS_REJECTED,
    ];

    /** @use HasFactory<SellerVerificationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'seller_id' => 'integer',
            'reviewed_by' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SellerVerificationDocument::class, 'seller_verification_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(SellerVerificationSubmission::class, 'seller_verification_id')->latest('submitted_at')->latest('id');
    }

    public function canSubmitApplication(): bool
    {
        return in_array($this->status, self::SUBMITTABLE_STATUSES, true);
    }

    public function isUnverified(): bool
    {
        return $this->status === self::STATUS_UNVERIFIED;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isVerifiedBusiness(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }
}
