<?php

namespace App\Services\Messaging;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalIndustryEvent;
use App\Models\RelationshipInstance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class RelationshipResolver
{
    /**
     * Resolve the currently valid, account-to-account relationships for one
     * proposal. Account activity is intentionally not considered here: an
     * inactive account gates messaging access but does not erase/end history.
     *
     * @return array<string, array<string, mixed>> keyed by stable source key
     */
    public function resolveForProposal(Proposal|int $proposal): array
    {
        if (is_int($proposal)) {
            $proposal = Proposal::query()->findOrFail($proposal);
        }

        $proposal->loadMissing([
            'student.studentProfile',
            'supervisor',
            'industryEvents',
        ]);

        $student = $proposal->student;
        if (!$student) {
            return [];
        }

        $groupId = $this->proposalGroupId($proposal, $student);
        $studentGroupId = $this->studentCanonicalGroupId($student);
        $studentMatchesProposalGroup = $groupId !== null && $studentGroupId === $groupId;
        $proposalGroup = $groupId === null ? null : AcademicGroup::query()->find($groupId);
        $groupIsActive = (bool) $proposalGroup?->is_active;
        $resolved = [];
        $supervisor = $proposal->supervisor;

        if ($student->hasRole('student')) {
            if ($supervisor?->hasRole('supervisor')) {
                $this->addRelationship(
                    $resolved,
                    'student_supervisor',
                    $student->id,
                    $supervisor->id,
                    $proposal,
                    $groupId,
                );
            }

            if ($groupId !== null && $groupIsActive && $studentMatchesProposalGroup) {
                foreach ($this->usersWithRole('department_head') as $departmentHead) {
                    if ($this->staffGroupId($departmentHead) !== $groupId) {
                        continue;
                    }

                    $this->addRelationship(
                        $resolved,
                        'student_department_head',
                        $student->id,
                        $departmentHead->id,
                        $proposal,
                        $groupId,
                    );
                }
            }
        }

        if (
            $supervisor?->hasRole('supervisor')
            && $groupId !== null
            && $groupIsActive
            && in_array($proposal->status, ['supervisor_approved', 'department_review', 'approved'], true)
        ) {
            foreach ($this->usersWithRole('department_head') as $departmentHead) {
                if ($this->staffGroupId($departmentHead) !== $groupId) {
                    continue;
                }

                $this->addRelationship(
                    $resolved,
                    'supervisor_department_head',
                    $supervisor->id,
                    $departmentHead->id,
                    $proposal,
                    $groupId,
                );
            }
        }

        $referral = $this->latestReferral($proposal);
        $managedGroup = $proposalGroup;
        $administrativeTrackingOpen = $this->administrativeTrackingIsOpen($proposal);

        if (
            $student->hasRole('student')
            && $proposal->status === 'approved'
            && $proposal->approved_at !== null
            && $referral !== null
            && $administrativeTrackingOpen
            && $managedGroup?->is_active
        ) {
            foreach ($managedGroup->industryLiaisons()->get([
                'users.id',
                'users.role',
                'users.roles',
                'users.academic_group',
                'users.academic_group_id',
                'users.is_active',
            ]) as $liaison) {
                if (!$liaison->hasRole('industry_liaison')) {
                    continue;
                }

                if ($supervisor?->hasRole('supervisor')) {
                    $this->addRelationship(
                        $resolved,
                        'industry_liaison_supervisor',
                        $liaison->id,
                        $supervisor->id,
                        $proposal,
                        $groupId,
                        $referral->id,
                    );
                }

                if ($student->hasRole('student')) {
                    foreach ($this->usersWithRole('department_head') as $departmentHead) {
                        if ($this->staffGroupId($departmentHead) !== $groupId) {
                            continue;
                        }

                        $this->addRelationship(
                            $resolved,
                            'industry_liaison_department_head',
                            $liaison->id,
                            $departmentHead->id,
                            $proposal,
                            $groupId,
                            $referral->id,
                        );
                    }
                }
            }
        }

        return $resolved;
    }

    private function proposalGroupId(Proposal $proposal, User $student): ?int
    {
        if ($proposal->academic_group_id) {
            return (int) $proposal->academic_group_id;
        }

        // Match the legacy department-review and liaison-scope fallback order:
        // profile canonical group first, then account canonical group.
        $profileGroupId = $student->studentProfile?->academic_group_id;
        if ($profileGroupId) {
            return (int) $profileGroupId;
        }

        return $student->academic_group_id ? (int) $student->academic_group_id : null;
    }

    private function studentCanonicalGroupId(User $student): ?int
    {
        $profile = $student->studentProfile;
        $profileGroupId = $profile?->academic_group_id ? (int) $profile->academic_group_id : null;
        $accountGroupId = $student->academic_group_id ? (int) $student->academic_group_id : null;

        if ($profileGroupId !== null && $accountGroupId !== null && $profileGroupId !== $accountGroupId) {
            return null;
        }

        $canonicalGroupId = $profileGroupId ?? $accountGroupId;
        $profileName = trim((string) $profile?->academic_group);
        $accountName = trim((string) $student->academic_group);

        if ($canonicalGroupId !== null) {
            $canonicalName = AcademicGroup::query()->whereKey($canonicalGroupId)->value('name');
            if ($canonicalName === null || ($profileName !== '' && $profileName !== $canonicalName)) {
                return null;
            }

            return $canonicalGroupId;
        }

        if ($profileName !== '' && $accountName !== '' && $profileName !== $accountName) {
            return null;
        }

        $legacyName = $profileName !== '' ? $profileName : $accountName;
        if ($legacyName === '') {
            return null;
        }

        $groupId = AcademicGroup::query()->where('name', $legacyName)->value('id');

        return $groupId === null ? null : (int) $groupId;
    }

    private function staffGroupId(User $staff): ?int
    {
        if ($staff->academic_group_id) {
            return (int) $staff->academic_group_id;
        }

        $legacyName = trim((string) $staff->academic_group);
        if ($legacyName === '') {
            return null;
        }

        $groupId = AcademicGroup::query()->where('name', $legacyName)->value('id');

        return $groupId === null ? null : (int) $groupId;
    }

    /** @return Collection<int, User> */
    private function usersWithRole(string $role): Collection
    {
        return User::query()
            ->where(function (Builder $query) use ($role): void {
                $query->where('role', $role)->orWhereJsonContains('roles', $role);
            })
            ->get(['id', 'role', 'roles', 'academic_group', 'academic_group_id', 'is_active'])
            ->filter(fn (User $user): bool => $user->hasRole($role))
            ->values();
    }

    private function latestReferral(Proposal $proposal): ?ProposalIndustryEvent
    {
        return $proposal->industryEvents
            ->where('event_type', 'referral')
            ->sortBy('id')
            ->last();
    }

    private function administrativeTrackingIsOpen(Proposal $proposal): bool
    {
        $latest = $proposal->industryEvents
            ->filter(fn (ProposalIndustryEvent $event): bool => in_array(
                $event->event_type,
                ['referral', 'status', 'final_result'],
                true,
            ))
            ->sortBy('id')
            ->last();

        if (!$latest || $latest->event_type === 'final_result') {
            return false;
        }

        if ($latest->event_type === 'referral') {
            return true;
        }

        return in_array($latest->administrative_status, [
            'referred',
            'in_progress',
            'awaiting_response',
        ], true);
    }

    /**
     * @param array<string, array<string, mixed>> $resolved
     */
    private function addRelationship(
        array &$resolved,
        string $type,
        int|string $firstUserId,
        int|string $secondUserId,
        Proposal $proposal,
        ?int $groupId,
        ?int $referralEventId = null,
    ): void {
        $firstUserId = (int) $firstUserId;
        $secondUserId = (int) $secondUserId;
        if ($firstUserId === $secondUserId) {
            return;
        }

        $lowId = min($firstUserId, $secondUserId);
        $highId = max($firstUserId, $secondUserId);
        if (!in_array($type, RelationshipInstance::RELATIONSHIP_TYPES, true)) {
            return;
        }

        $sourceKey = hash('sha256', implode('|', [
            $type,
            $lowId,
            $highId,
            (int) $proposal->id,
            $groupId ?? 'none',
            $referralEventId ?? 'none',
        ]));

        $resolved[$sourceKey] = [
            'public_id' => null,
            'relationship_type' => $type,
            'participant_low_id' => $lowId,
            'participant_high_id' => $highId,
            'proposal_id' => (int) $proposal->id,
            'academic_group_id' => $groupId,
            'referral_event_id' => $referralEventId,
            'source_key' => $sourceKey,
            'source_snapshot' => [
                'proposal_id' => (int) $proposal->id,
                'academic_group_id' => $groupId,
                'referral_event_id' => $referralEventId,
            ],
        ];
    }
}
