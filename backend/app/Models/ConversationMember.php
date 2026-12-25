<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ConversationMember extends Model
{
    protected $fillable = [
        'conversation_id',
        'slot',
        'user_id',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'slot' => 'integer',
            'joined_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Conversation members are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Conversation membership history is permanent.');
        });
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
