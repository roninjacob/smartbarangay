<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Support\ActivityEvents;
use Illuminate\Http\Request;

/**
 * The only writer of audit_logs. Rows are append-only (the model refuses updates and deletes). Security events
 * also keep the IP address and a shortened browser string. Callers pass only safe values: never passwords,
 * hashes, tokens, session ids, QR payloads or device secrets.
 */
class ActivityRecorder
{
    public function record(string $event, ?int $actorId, ?int $targetId, array $old = [], array $new = [], ?Request $request = null): AuditLog
    {
        $log = new AuditLog;
        $log->forceFill([
            'user_id' => $actorId, 'action' => $event, 'target_id' => $targetId,
            'category' => ActivityEvents::category($event)->value,
            'old_values' => $old, 'new_values' => $new, 'created_at' => now('UTC'),
            'ip_address' => $request ? mb_substr((string) $request->ip(), 0, 45) : null,
            'user_agent' => $request && filled($request->userAgent()) ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ])->save();

        return $log;
    }

    /** A sign-in or password event. The request supplies the IP address and browser. */
    public function security(string $event, Request $request, ?int $actorId, ?int $targetId, array $details = []): AuditLog
    {
        return $this->record($event, $actorId, $targetId, [], $details, $request);
    }
}
