<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogger
{
    public function log(
        ?User $actor,
        string $action,
        string $targetType,
        int $targetId,
        ?string $reason = null,
        array $before = [],
        array $after = [],
        ?Request $request = null,
    ): AdminAuditLog {
        return AdminAuditLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'reason' => $reason,
            'before_state' => $before !== [] ? $before : null,
            'after_state' => $after !== [] ? $after : null,
            'ip_address' => $request?->ip(),
            'created_at' => now(),
        ]);
    }
}
