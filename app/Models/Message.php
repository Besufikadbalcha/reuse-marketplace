<?php

namespace App\Models;

use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['conversation_id', 'sender_id', 'body', 'attachment_path', 'read_at'])]
class Message extends Model
{
    public const ATTACHMENT_PATH_PREFIX = 'message-attachments/';

    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasAttachment(): bool
    {
        return is_string($this->attachment_path) && $this->attachment_path !== '';
    }

    public function attachmentUrl(): string
    {
        return route('messages.images.show', [$this->conversation_id, $this->id]);
    }

    public function isPrivateImagePath(?int $conversationId = null, ?int $senderId = null): bool
    {
        if (! is_string($this->attachment_path)) {
            return false;
        }

        $conversationPattern = $conversationId === null ? '\d+' : (string) $conversationId;
        $senderPattern = $senderId === null ? '\d+' : (string) $senderId;
        $pattern = '/^'.preg_quote(self::ATTACHMENT_PATH_PREFIX, '/')
            .$conversationPattern.'\/'.$senderPattern.'\/[A-Za-z0-9_-]{36,64}\.(?:jpeg|jpg|png|webp)$/';

        return preg_match($pattern, $this->attachment_path) === 1;
    }
}
