<?php

namespace App\Services;

use App\Models\CollectionCenter;
use App\Models\Organization;

/**
 * Create/update/delete of an organization's physical drop-off centers.
 */
class CollectionCenterService
{
    private const FIELDS = ['name', 'address', 'latitude', 'longitude', 'phone', 'office_hours', 'is_active'];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Organization $organization, array $data): CollectionCenter
    {
        $center = $organization->centers()->create(array_intersect_key($data, array_flip(self::FIELDS)));

        $this->audit->log('collection_center.created', $center, organizationId: $organization->id);

        return $center;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CollectionCenter $center, array $data): CollectionCenter
    {
        $attributes = array_intersect_key($data, array_flip(self::FIELDS));
        $old = $center->only(array_keys($attributes));
        $center->update($attributes);

        $this->audit->log('collection_center.updated', $center, $old, $attributes,
            organizationId: $center->organization_id);

        return $center;
    }

    public function delete(CollectionCenter $center): void
    {
        $this->audit->log('collection_center.deleted', $center, organizationId: $center->organization_id);
        $center->delete();
    }
}
