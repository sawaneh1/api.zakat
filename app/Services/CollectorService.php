<?php

namespace App\Services;

use App\Models\CollectionRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Org-admin management of an organization's Zakat collectors, plus collector
 * performance metrics.
 */
class CollectorService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Register a collector user tied to an organization.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, Organization $organization, User $actor): User
    {
        $collector = User::create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => User::ROLE_COLLECTOR,
            'organization_id' => $organization->id,
            'country_code' => $organization->country_code,
        ]);

        $this->audit->log('collector.registered', $collector, actor: $actor, organizationId: $organization->id);

        return $collector;
    }

    /** Revoke collector access: back to a plain donor, detached from the org. */
    public function deactivate(User $collector, User $actor): void
    {
        $orgId = $collector->organization_id;
        $collector->update(['role' => User::ROLE_DONOR, 'organization_id' => null]);

        $this->audit->log('collector.deactivated', $collector, actor: $actor, organizationId: $orgId);
    }

    /**
     * Performance summary for a collector.
     *
     * @return array<string, mixed>
     */
    public function performance(User $collector): array
    {
        $done = [
            CollectionRequest::STATUS_COLLECTED,
            CollectionRequest::STATUS_RECEIVED,
            CollectionRequest::STATUS_VERIFIED,
            CollectionRequest::STATUS_DISTRIBUTED,
        ];

        $base = CollectionRequest::query()->where('assigned_collector_id', $collector->id);

        return [
            'assigned_total' => (clone $base)->count(),
            'completed_total' => (clone $base)->whereIn('status', $done)->count(),
            'distributed_total' => (clone $base)->where('status', CollectionRequest::STATUS_DISTRIBUTED)->count(),
            'value_collected' => (string) ((clone $base)->whereNotNull('collector_confirmed_at')->sum('estimated_value') ?? '0'),
        ];
    }

    /** Upcoming/active jobs for a collector. @return Collection<int, CollectionRequest> */
    public function scheduleFor(User $collector): Collection
    {
        return CollectionRequest::query()
            ->where('assigned_collector_id', $collector->id)
            ->whereIn('status', [CollectionRequest::STATUS_SCHEDULED, CollectionRequest::STATUS_IN_PROGRESS])
            ->orderBy('scheduled_at')
            ->get();
    }
}
