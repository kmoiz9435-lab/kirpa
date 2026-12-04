<?php

namespace App\Services;

use App\Models\ReturnAuditLog;

/** Append-only trail for return lifecycle events. */
class ReturnAuditService
{
    public function log(string $type, int $id, string $action, ?int $userId, array $changes = []): ReturnAuditLog
    {
        return ReturnAuditLog::create([
            'return_type' => $type,
            'return_id' => $id,
            'action' => $action,
            'user_id' => $userId,
            'changes' => $changes,
        ]);
    }
}
