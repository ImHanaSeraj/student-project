<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

class Message extends Model
{
    protected $fillable = [
        'public_id',
        'conversation_id',
        'sender_user_id',
        'body',
        'idempotency_key',
    ];

    protected static function booted(): void
    {
        static::creating(function (Message $message): void {
            $message->public_id ??= (string) Str::uuid();
        });

        static::updating(function (): never {
            throw new LogicException('Message history is immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Message history is permanent and cannot be deleted.');
        });
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class)->orderBy('id');
    }
}
