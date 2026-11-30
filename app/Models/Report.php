<?php

namespace App\Models;

use Database\Factories\ReportFactory;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'reporter_id',
    'product_id',
    'reported_user_id',
    'reason',
    'explanation',
    'status',
    'resolution',
    'review_note',
    'reviewed_by',
    'reviewed_at',
    'open_token',
])]
class Report extends Model
{
    public const REASON_MISLEADING = 'misleading_information';

    public const REASON_PROHIBITED = 'prohibited_item';

    public const REASON_SPAM = 'spam';

    public const REASON_COUNTERFEIT = 'counterfeit';

    public const REASON_OTHER = 'other';

    public const REASONS = [
        self::REASON_MISLEADING => 'Misleading information',
        self::REASON_PROHIBITED => 'Prohibited item',
        self::REASON_SPAM => 'Spam or duplicate listing',
        self::REASON_COUNTERFEIT => 'Counterfeit or copied item',
        self::REASON_OTHER => 'Something else',
    ];

    public const STATUS_OPEN = 'open';

    public const STATUS_REVIEWED = 'reviewed';

    public const RESOLUTION_REVIEWED = 'reviewed';

    public const RESOLUTION_DISMISSED = 'dismissed';

    public const RESOLUTION_ACTION_TAKEN = 'action_taken';

    public const RESOLUTIONS = [
        self::RESOLUTION_REVIEWED => 'Reviewed',
        self::RESOLUTION_DISMISSED => 'Dismissed',
        self::RESOLUTION_ACTION_TAKEN => 'Moderation action taken',
    ];

    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    protected $table = 'product_reports';

    protected function casts(): array
    {
        return [
            'reporter_id' => 'integer',
            'product_id' => 'integer',
            'reported_user_id' => 'integer',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    #[Scope]
    protected function reviewed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_REVIEWED);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function reasonLabel(): string
    {
        return __(self::REASONS[$this->reason] ?? ucfirst(str_replace('_', ' ', (string) $this->reason)));
    }

    public function statusLabel(): string
    {
        return __(ucfirst((string) $this->status));
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_OPEN => 'cream',
            self::STATUS_REVIEWED => 'mint',
            default => 'sage',
        };
    }

    public function resolutionLabel(): string
    {
        return __(self::RESOLUTIONS[$this->resolution] ?? '—');
    }

    public function resolutionTone(): string
    {
        return match ($this->resolution) {
            self::RESOLUTION_REVIEWED => 'mint',
            self::RESOLUTION_DISMISSED => 'sage',
            self::RESOLUTION_ACTION_TAKEN => 'blush',
            default => 'sage',
        };
    }

    public function targetType(): string
    {
        return $this->product_id !== null ? 'product' : 'seller';
    }

    public function targetTypeLabel(): string
    {
        return $this->targetType() === 'product' ? __('Product') : __('Seller');
    }

    public function targetTitle(): string
    {
        return $this->product?->title ?? $this->reportedUser?->name ?? __('Unknown');
    }

    public static function hasOpenReportFor(Authenticatable $user, Model $target): bool
    {
        $query = static::query()
            ->where('reporter_id', $user->getAuthIdentifier())
            ->where('status', self::STATUS_OPEN);

        if ($target instanceof Product) {
            return $query->where('product_id', $target->id)
                ->whereNull('reported_user_id')
                ->exists();
        }

        if ($target instanceof User) {
            return $query->where('reported_user_id', $target->id)
                ->whereNull('product_id')
                ->exists();
        }

        return false;
    }
}
