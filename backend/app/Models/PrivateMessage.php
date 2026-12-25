<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

/** Canonical immutable text message. This model does not expose an API or attachment flow. */
class PrivateMessage extends Model
{
    protected $fillable = [
        'public_id',
        'private_conversation_id',
        'sender_user_id',
        'body',
        'idempotency_key',
    ];

    protected static function booted(): void
    {
        static::creating(function (PrivateMessage $message): void {
            $message->public_id ??= (string) Str::uuid();
        });

        static::updating(function (): never {
            throw new LogicException('Canonical message history is immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Canonical message history is permanent.');
        });
    }

    public function privateConversation(): BelongsTo
    {
        return $this->belongsTo(PrivateConversation::class, 'private_conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PrivateMessageAttachment::class, 'private_message_id')->orderBy('id');
    }
}
