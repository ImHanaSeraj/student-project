<?php

namespace App\Models;

use App\Services\Messaging\ConversationLifecycleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

class Conversation extends Model
{
    public const STATUS_PROVISIONING = 'provisioning';
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'public_id',
        'relationship_instance_id',
        'status',
        'opened_at',
        'closed_at',
        'close_reason',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Conversation $conversation): void {
            $conversation->public_id ??= (string) Str::uuid();
            $conversation->status ??= self::STATUS_PROVISIONING;
        });

        static::updating(function (Conversation $conversation): void {
            if (
                $conversation->getOriginal('status') === self::STATUS_CLOSED
                && $conversation->status !== self::STATUS_CLOSED
            ) {
                throw new LogicException('A closed conversation cannot be reopened.');
            }

            if (
                $conversation->isDirty('relationship_instance_id')
                && (int) $conversation->relationship_instance_id !== (int) $conversation->getOriginal('relationship_instance_id')
            ) {
                throw new LogicException('A conversation relationship instance is immutable.');
            }
        });

        static::deleting(function (): never {
            throw new LogicException('Conversation history is permanent and cannot be deleted.');
        });
    }

    /**
     * Create the conversation and its two fixed account-ID members atomically.
     *
     * The source Proposal is locked first, matching the Phase 1 lifecycle
     * service's serialization point. The resolver is checked again so a stale
     * or manually-invalidated ledger row cannot open a messaging thread.
     */
    public static function createForRelationship(RelationshipInstance|int $relationship): self
    {
        return app(ConversationLifecycleService::class)->createForRelationship($relationship);
    }

    public function relationshipInstance(): BelongsTo
    {
        return $this->belongsTo(RelationshipInstance::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ConversationMember::class)->orderBy('slot');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }
}
