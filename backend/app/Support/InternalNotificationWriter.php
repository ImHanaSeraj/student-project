<?php

namespace App\Support;

use App\Models\AcademicGroup;
use App\Models\InternalNotification;
use App\Models\Proposal;
use App\Models\User;

class InternalNotificationWriter
{
    public static function send(User $recipient, string $type, string $title, string $message, ?Proposal $proposal, string $key): void
    {
        InternalNotification::query()->firstOrCreate(
            ['recipient_id' => $recipient->id, 'dedupe_key' => $key],
            ['type' => $type, 'title' => $title, 'message' => $message, 'proposal_id' => $proposal?->id],
        );
    }

    public static function activeAdminsExcept(int $excludedUserId): iterable
    {
        return User::query()->where('is_active', true)->get(['id', 'role', 'roles'])
            ->filter(fn (User $user) => (int) $user->id !== $excludedUserId && $user->hasRole('admin'));
    }

    public static function departmentHeads(Proposal $proposal): iterable
    {
        $groupId = $proposal->academic_group_id
            ?: $proposal->student?->studentProfile?->academic_group_id
            ?: $proposal->student?->academic_group_id;
        $group = $proposal->academicGroup
            ?: AcademicGroup::query()->find($groupId);
        if (!$group) {
            return [];
        }

        return User::query()->where('is_active', true)->get()->filter(function (User $user) use ($group) {
            return $user->hasRole('department_head')
                && ((int) $user->academic_group_id === (int) $group->id
                    || (!$user->academic_group_id && $user->academic_group === $group->name));
        });
    }

    public static function industryLiaisons(Proposal $proposal): iterable
    {
        if (!$proposal->academic_group_id) {
            return [];
        }
        $group = $proposal->academicGroup ?: AcademicGroup::query()->find($proposal->academic_group_id);
        if (!$group) {
            return [];
        }
        return $group->industryLiaisons()->where('users.is_active', true)->get()
            ->filter(fn (User $user) => $user->hasRole('industry_liaison'));
    }
}
