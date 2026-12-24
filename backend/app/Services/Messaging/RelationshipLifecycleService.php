<?php

namespace App\Services\Messaging;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalIndustryEvent;
use App\Models\RelationshipInstance;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RelationshipLifecycleService
{
    public function __construct(private readonly RelationshipResolver $resolver)
    {
    }

    /**
     * Reconcile all relationship episodes sourced by one proposal. Existing
     * episodes are only closed; a later revalidation creates a new episode.
     *
     * @return Collection<int, RelationshipInstance> currently open episodes
     */
    public function reconcileProposal(Proposal|int $proposal, ?DateTimeInterface $at = null): Collection
    {
        $proposalId = $proposal instanceof Proposal ? (int) $proposal->getKey() : $proposal;
        $endedAt = $at ?? now();

        return DB::transaction(function () use ($proposalId, $endedAt): Collection {
            // This parent-row lock serializes lifecycle writes for the source.
            $lockedProposal = Proposal::query()
                ->whereKey($proposalId)
                ->lockForUpdate()
                ->firstOrFail();

            $desired = $this->resolver->resolveForProposal($lockedProposal);
            $openInstances = RelationshipInstance::query()
                ->where('proposal_id', $proposalId)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->get();

            foreach ($openInstances as $instance) {
                if (isset($desired[$instance->source_key])) {
                    unset($desired[$instance->source_key]);
                    continue;
                }

                $instance->ended_at = $endedAt;
                $instance->end_reason = $this->endReasonFor($instance, $lockedProposal);
                $instance->save();
            }

            foreach ($desired as $relationship) {
                $nextEpisode = (int) RelationshipInstance::query()
                    ->where('source_key', $relationship['source_key'])
                    ->max('episode_number') + 1;

                $relationship['episode_number'] = $nextEpisode;
                $relationship['started_at'] = $endedAt;
                $relationship['ended_at'] = null;
                $relationship['end_reason'] = null;

                RelationshipInstance::query()->create($relationship);
            }

            return RelationshipInstance::query()
                ->where('proposal_id', $proposalId)
                ->whereNull('ended_at')
                ->orderBy('id')
                ->get();
        }, 3);
    }

    private function endReasonFor(RelationshipInstance $instance, Proposal $proposal): string
    {
        if ($instance->academic_group_id !== null) {
            $group = AcademicGroup::query()->find($instance->academic_group_id);
            if (!$group || !$group->is_active) {
                return 'group_deactivated';
            }
        }

        if (str_starts_with($instance->relationship_type, 'industry_liaison_')) {
            if ($proposal->status !== 'approved' || $proposal->approved_at === null) {
                return 'proposal_status_changed';
            }

            $latestTrackingEvent = ProposalIndustryEvent::query()
                ->where('proposal_id', $proposal->id)
                ->whereIn('event_type', ['referral', 'status', 'final_result'])
                ->orderByDesc('id')
                ->first();

            if ($latestTrackingEvent?->event_type === 'final_result') {
                return 'final_result_recorded';
            }

            if (in_array($latestTrackingEvent?->administrative_status, ['completed', 'closed'], true)) {
                return 'administrative_tracking_completed';
            }

            if (!$instance->referral_event_id) {
                return 'referral_invalidated';
            }

            return 'liaison_scope_changed';
        }

        if (
            $instance->relationship_type === 'supervisor_department_head'
            && !in_array($proposal->status, ['supervisor_approved', 'department_review', 'approved'], true)
        ) {
            return 'proposal_status_changed';
        }

        if (!$this->participantsStillHaveRequiredRoles($instance)) {
            return 'role_removed';
        }

        return 'relationship_no_longer_valid';
    }

    private function participantsStillHaveRequiredRoles(RelationshipInstance $instance): bool
    {
        $low = $instance->participantLow()->first();
        $high = $instance->participantHigh()->first();
        if (!$low || !$high) {
            return false;
        }

        return match ($instance->relationship_type) {
            'student_supervisor' =>
                ($low->hasRole('student') && $high->hasRole('supervisor'))
                || ($high->hasRole('student') && $low->hasRole('supervisor')),
            'student_department_head' =>
                ($low->hasRole('student') && $high->hasRole('department_head'))
                || ($high->hasRole('student') && $low->hasRole('department_head')),
            'supervisor_department_head' =>
                ($low->hasRole('supervisor') && $high->hasRole('department_head'))
                || ($high->hasRole('supervisor') && $low->hasRole('department_head')),
            'industry_liaison_supervisor' =>
                ($low->hasRole('industry_liaison') && $high->hasRole('supervisor'))
                || ($high->hasRole('industry_liaison') && $low->hasRole('supervisor')),
            'industry_liaison_department_head' =>
                ($low->hasRole('industry_liaison') && $high->hasRole('department_head'))
                || ($high->hasRole('industry_liaison') && $low->hasRole('department_head')),
            default => false,
        };
    }
}
