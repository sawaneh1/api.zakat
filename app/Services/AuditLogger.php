<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Records important actions to an append-only audit trail. Inject this into any
 * service and call log() after a state change to capture who did what, when,
 * from where, and the before/after values.
 */
class AuditLogger
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function log(
        string $action,
        ?Model $auditable = null,
        array $old = [],
        array $new = [],
        ?User $actor = null,
        ?string $organizationId = null,
    ): AuditLog {
        $actor ??= auth()->user();
        $request = request();

        return AuditLog::create([
            'user_id' => $actor?->id,
            'actor_role' => $actor?->role,
            'organization_id' => $organizationId ?? $actor?->organization_id,
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $old !== [] ? $old : null,
            'new_values' => $new !== [] ? $new : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 1000) : null,
        ]);
    }
}
