<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Support\ActivityEvents;
use Illuminate\Http\Request;

/**
 * Ito lang ang nagsusulat sa audit_logs. Dagdag lang ang rows (tinatanggihan ng model ang update at delete). Sa
 * security events, may IP address at maikling browser string. Ligtas na values lang ang ipinapasa: bawal ang password,
 * hash, token, session id, QR payload at device secret.
 */
class ActivityRecorder
{
    /** Nagsusulat ng isang entry sa Activity log, kasama ang luma at bagong values. */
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

    /** Sign-in o password event. Galing sa request ang IP address at browser. */
    public function security(string $event, Request $request, ?int $actorId, ?int $targetId, array $details = []): AuditLog
    {
        return $this->record($event, $actorId, $targetId, [], $details, $request);
    }
}
