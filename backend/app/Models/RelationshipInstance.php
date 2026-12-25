<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use LogicException;

class RelationshipInstance extends Model
{
    public const RELATIONSHIP_TYPES = [
        'student_supervisor',
        'student_department_head',
        'supervisor_department_head',
        'industry_liaison_supervisor',
        'industry_liaison_department_head',
    ];

    protected $fillable = [
        'public_id',
        'relationship_type',
        'participant_low_id',
        'participant_high_id',
        'proposal_id',
        'academic_group_id',
        'referral_event_id',
        'source_key',
        'episode_number',
        'started_at',
        'ended_at',
        'end_reason',
        'source_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'source_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (RelationshipInstance $instance): void {
            if (!in_array($instance->relationship_type, self::RELATIONSHIP_TYPES, true)) {
                throw new LogicException('The requested relationship type is not allowed.');
            }

            if (
                !$instance->participant_low_id
                || !$instance->participant_high_id
                || (int) $instance->participant_low_id >= (int) $instance->participant_high_id
            ) {
                throw new LogicException('Relationship participants must be distinct and stored in sorted account-ID order.');
            }

            if ((int) $instance->episode_number < 1 || $instance->ended_at !== null) {
                throw new LogicException('A relationship instance must start as an open, numbered episode.');
            }

            $instance->public_id ??= (string) Str::uuid();
        });

        static::updating(function (RelationshipInstance $instance): void {
            if ($instance->getOriginal('ended_at') !== null) {
                throw new LogicException('A closed relationship instance is immutable.');
            }

            $allowedChanges = ['ended_at', 'end_reason', 'updated_at'];
            $unexpectedChanges = array_diff(array_keys($instance->getDirty()), $allowedChanges);
            if ($unexpectedChanges !== []) {
                throw new LogicException('Relationship source and participants are immutable after creation.');
            }

            if (
                $instance->isDirty('ended_at')
                && ($instance->ended_at === null || blank($instance->end_reason))
            ) {
                throw new LogicException('Closing a relationship instance requires an end time and reason.');
            }

            if (!$instance->isDirty('ended_at') && $instance->isDirty('end_reason')) {
                throw new LogicException('An end reason can only be recorded while closing an open instance.');
            }
        });

        static::deleting(function (): never {
            throw new LogicException('Relationship instance history is permanent and cannot be deleted.');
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

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function academicGroup(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class);
    }

    public function referralEvent(): BelongsTo
    {
        return $this->belongsTo(ProposalIndustryEvent::class, 'referral_event_id');
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class, 'relationship_instance_id', 'id');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    public function includesParticipant(User|int $user): bool
    {
        $userId = $user instanceof User ? (int) $user->getKey() : $user;

        return $userId === (int) $this->participant_low_id
            || $userId === (int) $this->participant_high_id;
    }

    /**
     * Active participants retain access to their own history after an episode
     * ends. Account deactivation gates access without changing this ledger row.
     */
    public function allowsHistoryAccessFor(User $user): bool
    {
        return (bool) $user->is_active && $this->includesParticipant($user);
    }

    /** New messages are allowed only for an active account in an open episode. */
    public function allowsSendingFor(User $user): bool
    {
        return $this->isOpen() && $this->allowsHistoryAccessFor($user);
    }
}
