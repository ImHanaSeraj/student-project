<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Immutable pointer to a preserved legacy conversation; it owns no copied history. */
class PrivateConversationLegacySource extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'private_conversation_id',
        'legacy_conversation_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Legacy source mappings are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Legacy source mappings are permanent.');
        });
    }

    public function privateConversation(): BelongsTo
    {
        return $this->belongsTo(PrivateConversation::class, 'private_conversation_id');
    }

    public function legacyConversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'legacy_conversation_id');
    }
}
