<?php

namespace App\Services;

use App\Models\Country;
use App\Support\CurrentCountry;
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
            'country_code' => $this->countryFor($auditable, $actor),
            'user_id' => $actor?->id,
            'actor_role' => $actor?->role,
            'organization_id' => $organizationId ?? $actor?->organization_id,
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            // A country's key is its code, not a uuid; country_code already holds it.
            'auditable_id' => $auditable instanceof Country ? null : $auditable?->getKey(),
            'old_values' => $old !== [] ? $old : null,
            'new_values' => $new !== [] ? $new : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 1000) : null,
        ]);
    }

    /** The country whose admins should see this entry; null is owner-only. */
    private function countryFor(?Model $auditable, ?User $actor): ?string
    {
        if ($auditable instanceof Country) {
            return $auditable->code;
        }

        return $auditable?->getAttribute('country_code')
            ?? app(CurrentCountry::class)->code()
            ?? ($actor?->isSuperAdmin() ? null : $actor?->country_code);
    }
}
