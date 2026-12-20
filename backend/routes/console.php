<?php

use App\Models\AcademicGroup;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('academic-groups:audit', function () {
    $canonicalGroups = AcademicGroup::query()
        ->get(['id', 'name', 'is_active'])
        ->keyBy('id');
    $rows = [];
    $counts = [
        'missing_account_group' => 0,
        'unregistered_group_id' => 0,
        'conflicting_account_profile_group' => 0,
        'inactive_assigned_group' => 0,
        'legacy_label_mismatch' => 0,
    ];

    User::query()
        ->with([
            'academicGroup:id,name,is_active',
            'studentProfile:id,user_id,academic_group,academic_group_id',
            'studentProfile.academicGroup:id,name,is_active',
        ])
        ->orderBy('id')
        ->chunkById(500, function ($users) use (&$rows, &$counts, $canonicalGroups) {
            foreach ($users as $user) {
                $userGroup = $user->academic_group;
                $profileGroup = $user->studentProfile?->academic_group;
                $userGroupId = $user->academic_group_id;
                $profileGroupId = $user->studentProfile?->academic_group_id;
                $resolvedGroupId = $user->academicGroupId();
                $resolvedGroup = $resolvedGroupId ? $canonicalGroups->get($resolvedGroupId) : null;
                $issues = [];

                if (!$resolvedGroupId) {
                    $issues[] = 'missing_account_group';
                    $counts['missing_account_group']++;
                } elseif (!$resolvedGroup) {
                    $issues[] = 'unregistered_group_id';
                    $counts['unregistered_group_id']++;
                } elseif (!$resolvedGroup->is_active) {
                    $issues[] = 'inactive_assigned_group';
                    $counts['inactive_assigned_group']++;
                }

                if ($userGroupId && $profileGroupId && (int) $userGroupId !== (int) $profileGroupId) {
                    $issues[] = 'conflicting_account_profile_group';
                    $counts['conflicting_account_profile_group']++;
                }

                $accountCanonicalGroup = $userGroupId ? $canonicalGroups->get($userGroupId) : null;
                $profileCanonicalGroup = $profileGroupId ? $canonicalGroups->get($profileGroupId) : null;
                if (
                    ($accountCanonicalGroup && $userGroup && $accountCanonicalGroup->name !== $userGroup)
                    || ($profileCanonicalGroup && $profileGroup && $profileCanonicalGroup->name !== $profileGroup)
                ) {
                    $issues[] = 'legacy_label_mismatch';
                    $counts['legacy_label_mismatch']++;
                }

                if ($issues) {
                    $rows[] = [
                        $user->id,
                        $user->email,
                        implode(',', $user->roleNames()),
                        $userGroup ?: '—',
                        $userGroupId ?: '—',
                        $profileGroup ?: '—',
                        $profileGroupId ?: '—',
                        implode(', ', $issues),
                    ];
                }
            }
        });

    $this->table(
        ['ID', 'Email', 'Roles', 'Account group', 'Account group ID', 'Profile group', 'Profile group ID', 'Issues'],
        $rows,
    );
    $this->info('Read-only audit totals: '.json_encode($counts, JSON_UNESCAPED_UNICODE));
})->purpose('Read-only audit of academic group assignments across all user accounts');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
