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
    public function __construct(
        private readonly RelationshipResolver $resolver,
        private readonly ConversationLifecycleService $conversationLifecycle,
    ) {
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
                    // Repair an open episode created before conversation provisioning was
                    // connected to this lifecycle. The lifecycle service is idempotent and
                    // enforces the unique relationship-instance boundary.
                    $this->conversationLifecycle->createForRelationship($instance);
                    unset($desired[$instance->source_key]);
                    continue;
                }

                $this->conversationLifecycle->endRelationshipInstance(
                    $instance,
                    $endedAt,
                    $this->endReasonFor($instance, $lockedProposal),
                );
            }

            foreach ($desired as $relationship) {
                $nextEpisode = (int) RelationshipInstance::query()
                    ->where('source_key', $relationship['source_key'])
                    ->max('episode_number') + 1;

                $relationship['episode_number'] = $nextEpisode;
                $relationship['started_at'] = $endedAt;
                $relationship['ended_at'] = null;
                $relationship['end_reason'] = null;

                $instance = RelationshipInstance::query()->create($relationship);
                $this->conversationLifecycle->createForRelationship($instance);
            }

            return RelationshipInstance::query()
                ->where('proposal_id', $proposalId)
                ->whereNull('ended_at')
                ->orderBy('id')
                ->get();
        }, 3);
    }

    /** Reconcile several sources in stable order inside the caller's transaction. */
    public function reconcileProposals(iterable $proposalIds, ?DateTimeInterface $at = null): Collection
    {
        $ids = collect($proposalIds)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->sort()
            ->values();

        return DB::transaction(function () use ($ids, $at): Collection {
            $reconciled = collect();
            foreach ($ids as $id) {
                $reconciled = $reconciled->concat($this->reconcileProposal((int) $id, $at));
            }

            return $reconciled->values();
        });
    }

    /** Reconcile every proposal directly or historically associated with a user. */
    public function reconcileForUser(User|int $user, iterable $relatedGroupIds = []): Collection
    {
        $account = $user instanceof User
            ? $user
            : User::query()->with('studentProfile')->find($user);
        $userId = $user instanceof User ? (int) $user->getKey() : (int) $user;
        $groupReferences = collect($relatedGroupIds);
        if ($account) {
            $account->loadMissing('studentProfile');
            $groupReferences = $groupReferences->merge([
                $account->academic_group_id,
                $account->academic_group,
                $account->studentProfile?->academic_group_id,
                $account->studentProfile?->academic_group,
            ]);
        }
        $groupIds = $this->normalizeGroupIds($groupReferences);
        $proposalIds = Proposal::query()
            ->where(function ($query) use ($userId, $groupIds): void {
                $query->where('student_id', $userId)
                    ->orWhere('supervisor_id', $userId);
                if ($groupIds->isNotEmpty()) {
                    $query->orWhereIn('academic_group_id', $groupIds);
                }
            })
            ->pluck('id');
        $proposalIds = $proposalIds->merge(RelationshipInstance::query()
            ->where(function ($query) use ($userId): void {
                $query->where('participant_low_id', $userId)
                    ->orWhere('participant_high_id', $userId);
            })
            ->pluck('proposal_id'));

        if ($groupIds->isNotEmpty()) {
            $proposalIds = $proposalIds->merge($this->proposalIdsForGroups($groupIds));
        }

        return $this->reconcileProposals($proposalIds);
    }

    /** Reconcile all proposals whose canonical or legacy scope uses these groups. */
    public function reconcileForGroups(iterable $groupIds): Collection
    {
        return $this->reconcileProposals($this->proposalIdsForGroups($groupIds));
    }

    /** @return Collection<int, int> */
    private function normalizeGroupIds(iterable $groupReferences): Collection
    {
        $references = collect($groupReferences)->filter(fn ($value): bool => $value !== null && $value !== '');
        $ids = $references
            ->filter(fn ($value): bool => is_numeric($value))
            ->map(fn ($value): int => (int) $value)
            ->filter(fn (int $id): bool => $id > 0);
        $names = $references
            ->filter(fn ($value): bool => is_string($value) && !is_numeric($value))
            ->map(fn (string $name): string => trim($name))
            ->filter(fn (string $name): bool => $name !== '')
            ->unique()
            ->values();

        if ($names->isNotEmpty()) {
            $ids = $ids->merge(AcademicGroup::query()->whereIn('name', $names)->pluck('id'));
        }

        return $ids->unique()->values();
    }

    /** @return Collection<int, int> */
    private function proposalIdsForGroups(iterable $groupIds): Collection
    {
        $ids = $this->normalizeGroupIds($groupIds);
        if ($ids->isEmpty()) {
            return collect();
        }

        $names = AcademicGroup::query()->whereIn('id', $ids)->pluck('name');
        $proposalIds = Proposal::query()
            ->whereIn('academic_group_id', $ids)
            ->orWhere(function ($query) use ($ids, $names): void {
                $query->whereNull('academic_group_id')
                    ->where(function ($studentScope) use ($ids, $names): void {
                        $studentScope->whereHas('student', function ($studentQuery) use ($ids, $names): void {
                            $studentQuery->whereIn('academic_group_id', $ids)
                                ->orWhereIn('academic_group', $names);
                        })->orWhereHas('student.studentProfile', function ($profileQuery) use ($ids, $names): void {
                            $profileQuery->whereIn('academic_group_id', $ids)
                                ->orWhereIn('academic_group', $names);
                        });
                    });
            })
            ->pluck('id');

        return $proposalIds->merge(RelationshipInstance::query()
            ->whereIn('academic_group_id', $ids)
            ->pluck('proposal_id'))
            ->unique()
            ->values();
    }

    private function endReasonFor(RelationshipInstance $instance, Proposal $proposal): string
    {
        if ($instance->academic_group_id !== null) {
            $group = AcademicGroup::query()->find($instance->academic_group_id);
            if (!$group || !$group->is_active) {
                return 'group_deactivated';
            }
        }

        if (!$this->participantsStillHaveRequiredRoles($instance)) {
            return 'role_removed';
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
