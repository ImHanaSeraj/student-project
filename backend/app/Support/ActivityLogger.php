<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;

class ActivityLogger
{
    public static function record(
        ?User $actor,
        string $action,
        string $description,
        ?string $targetType = null,
        ?int $targetId = null,
        ?string $targetLabel = null,
        array $metadata = [],
    ): ActivityLog {
        return ActivityLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'description' => $description,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_label' => $targetLabel,
            'metadata' => $metadata,
        ]);
    }
}
