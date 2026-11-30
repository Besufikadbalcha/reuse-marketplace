<?php

namespace App\Models;

use Database\Factories\SellerVerificationDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'seller_verification_id',
    'seller_verification_submission_id',
    'document_type',
    'private_path',
    'original_name',
])]
class SellerVerificationDocument extends Model
{
    public const TYPE_BUSINESS_REGISTRATION_CERTIFICATE = 'business_registration_certificate';

    public const TYPE_BUSINESS_LICENCE = 'business_licence';

    public const TYPE_ALTERNATIVE_EVIDENCE = 'alternative_evidence';

    public const TYPES = [
        self::TYPE_BUSINESS_REGISTRATION_CERTIFICATE,
        self::TYPE_BUSINESS_LICENCE,
        self::TYPE_ALTERNATIVE_EVIDENCE,
    ];

    public const MAX_PER_SUBMISSION = 5;

    public const PRIVATE_PATH_PREFIX = 'seller-verifications/';

    /** @use HasFactory<SellerVerificationDocumentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'seller_verification_id' => 'integer',
            'seller_verification_submission_id' => 'integer',
        ];
    }

    public function sellerVerification(): BelongsTo
    {
        return $this->belongsTo(SellerVerification::class, 'seller_verification_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(SellerVerificationSubmission::class, 'seller_verification_submission_id');
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            self::TYPE_BUSINESS_REGISTRATION_CERTIFICATE => __('Business registration certificate'),
            self::TYPE_BUSINESS_LICENCE => __('Business licence'),
            self::TYPE_ALTERNATIVE_EVIDENCE => __('Alternative evidence'),
            default => $type,
        };
    }

    public function isServableForSeller(int $sellerId): bool
    {
        if ($this->id === null || $this->seller_verification_id === null) {
            return false;
        }

        $verificationSellerId = $this->sellerVerification()->value('seller_id');

        if ($verificationSellerId === null || (int) $verificationSellerId !== $sellerId) {
            return false;
        }

        $pattern = '/^'.preg_quote(self::PRIVATE_PATH_PREFIX, '/').$sellerId.'\/'.$this->seller_verification_id.'\/[A-Za-z0-9_-]{36,64}\.(?:pdf|jpeg|jpg|png|webp)$/';

        return preg_match($pattern, (string) $this->private_path) === 1;
    }
}
