<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lifecycle for Zakat organizations: registration (pending), profile updates, and
 * the admin moderation actions (approve / reject / suspend). Every state change
 * is written to the audit trail.
 */
class OrganizationService
{
    private const PROFILE_FIELDS = [
        'name', 'description', 'logo_url', 'email', 'phone', 'website',
        'address', 'latitude', 'longitude', 'office_hours', 'services',
        'areas_served', 'accepts_in_kind',
    ];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Register a new organization (starts pending) and make the creator its
     * org_admin.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, User $creator): Organization
    {
        return DB::transaction(function () use ($data, $creator) {
            $organization = Organization::create(
                array_intersect_key($data, array_flip(self::PROFILE_FIELDS)) + [
                    'slug' => $this->uniqueSlug($data['slug'] ?? $data['name']),
                    'status' => Organization::STATUS_PENDING,
                ]
            );

            // The creator becomes this organization's admin (unless already staff
            // elsewhere or a super admin).
            if (! $creator->isAdmin() && ! $creator->organization_id) {
                $creator->update([
                    'role' => User::ROLE_ORG_ADMIN,
                    'organization_id' => $organization->id,
                ]);
            }

            $this->audit->log('organization.registered', $organization, actor: $creator,
                organizationId: $organization->id);

            return $organization;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Organization $organization, array $data): Organization
    {
        $attributes = array_intersect_key($data, array_flip(self::PROFILE_FIELDS));
        if (! empty($data['slug'])) {
            $attributes['slug'] = $this->uniqueSlug($data['slug'], $organization->id);
        }

        $old = $organization->only(array_keys($attributes));
        $organization->update($attributes);

        $this->audit->log('organization.updated', $organization, $old, $attributes,
            organizationId: $organization->id);

        return $organization;
    }

    /**
     * Allowed moves: pending → active|rejected, active → suspended,
     * suspended → active (reinstate), rejected → active (on appeal).
     */
    private const TRANSITIONS = [
        Organization::STATUS_ACTIVE => [Organization::STATUS_PENDING, Organization::STATUS_SUSPENDED, Organization::STATUS_REJECTED],
        Organization::STATUS_REJECTED => [Organization::STATUS_PENDING],
        Organization::STATUS_SUSPENDED => [Organization::STATUS_ACTIVE],
    ];

    public function approve(Organization $organization, User $admin, ?string $reason = null): Organization
    {
        return $this->transition($organization, Organization::STATUS_ACTIVE, $admin, [
            'verified_at' => now(),
            'verified_by' => $admin->id,
        ], 'organization.approved', $reason);
    }

    public function reject(Organization $organization, User $admin, ?string $reason = null): Organization
    {
        return $this->transition($organization, Organization::STATUS_REJECTED, $admin, [], 'organization.rejected', $reason);
    }

    public function suspend(Organization $organization, User $admin, ?string $reason = null): Organization
    {
        return $this->transition($organization, Organization::STATUS_SUSPENDED, $admin, [], 'organization.suspended', $reason);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function transition(
        Organization $organization,
        string $status,
        User $admin,
        array $extra,
        string $action,
        ?string $reason = null,
    ): Organization {
        if ($organization->is_default_recipient && $status !== Organization::STATUS_ACTIVE) {
            throw new \App\Exceptions\DomainException('This is the main organization of its country. Choose another one first.');
        }

        if (! in_array($organization->status, self::TRANSITIONS[$status] ?? [], true)) {
            throw new \App\Exceptions\DomainException(
                "An organization cannot move from {$organization->status} to {$status}."
            );
        }

        $old = ['status' => $organization->status];
        $organization->update(['status' => $status] + $extra);

        $this->audit->log($action, $organization, $old, array_filter(['status' => $status, 'reason' => $reason]), $admin,
            $organization->id);

        return $organization;
    }

    private function uniqueSlug(string $source, ?string $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'organization';
        $slug = $base;
        $suffix = 2;

        while (
            Organization::acrossCountries()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
