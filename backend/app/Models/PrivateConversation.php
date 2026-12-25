<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

/** Canonical, permanent private thread. No relationship-episode lifecycle applies. */
class PrivateConversation extends Model
{
    protected $fillable = [
        'public_id',
        'participant_low_id',
        'participant_high_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (PrivateConversation $conversation): void {
            $conversation->public_id ??= (string) Str::uuid();
        });

        static::updating(function (): never {
            throw new LogicException('Canonical conversation identity is immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Canonical conversation history is permanent.');
        });
    }

    public function participantLow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'participant_low_id');
    }

    public function participantHigh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'participant_high_id');
    }

    public function legacySources(): HasMany
    {
        return $this->hasMany(PrivateConversationLegacySource::class, 'private_conversation_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(PrivateMessage::class, 'private_conversation_id')->orderBy('created_at')->orderBy('id');
    }
}
