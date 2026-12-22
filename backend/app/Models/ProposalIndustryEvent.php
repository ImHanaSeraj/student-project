<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalIndustryEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'proposal_industry_events';

    protected $fillable = [
        'proposal_id',
        'actor_id',
        'actor_name',
        'actor_role',
        'event_type',
        'action_type',
        'title',
        'description',
        'occurred_at',
        'related_party',
        'outcome',
        'administrative_status',
        'result_status',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new \LogicException('Administrative liaison events are append-only.');
        });

        static::deleting(function (): never {
            throw new \LogicException('Administrative liaison events are permanent and cannot be deleted.');
        });
    }
}
