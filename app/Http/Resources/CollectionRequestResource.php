<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CollectionRequest */
class CollectionRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // The reference is shareable (QR / SMS), so personal details are only
        // returned to the payer, the organization's staff, a super admin, or
        // in the response that creates the request.
        $viewer = $request->user() ?? auth('sanctum')->user();
        $private = $this->wasRecentlyCreated
            || ($viewer && (
                $viewer->administers($this->country_code)
                || $viewer->id === $this->user_id
                || ($viewer->organization_id && $viewer->organization_id === $this->organization_id)
            ));
        $phone = (string) $this->contact_phone;

        return [
            'id' => $this->id,
            'country_code' => $this->country_code,
            'organization' => $this->organization ? ['name' => $this->organization->name, 'slug' => $this->organization->slug] : null,
            'center' => $this->center ? ['id' => $this->center->id, 'name' => $this->center->name, 'address' => $this->center->address] : null,
            'payer_name' => $private ? ($this->payer?->name ?? $this->guest_name) : null,
            'is_account_owned' => $this->user_id !== null,
            'reference' => $this->reference,
            'organization_id' => $this->organization_id,
            'collection_center_id' => $this->collection_center_id,
            'method' => $this->method,
            'status' => $this->status,
            'goods' => $this->goods,
            // Payer / contact
            'contact_phone' => $private ? $this->contact_phone : ($phone !== '' ? '•••'.substr($phone, -3) : null),
            'contact_alt' => $private ? $this->contact_alt : null,
            // Pickup location
            'address' => $private ? $this->address : null,
            'latitude' => $private ? $this->latitude : null,
            'longitude' => $private ? $this->longitude : null,
            'location_notes' => $private ? $this->location_notes : null,
            'preferred_date' => $this->preferred_date?->toDateString(),
            'preferred_time_slot' => $this->preferred_time_slot,
            'notes' => $private ? $this->notes : null,
            // Chain of custody
            'assigned_collector_id' => $this->assigned_collector_id,
            'scheduled_at' => $this->scheduled_at,
            'estimated_weight' => $this->estimated_weight,
            'estimated_value' => $this->estimated_value,
            'collector_notes' => $private ? $this->collector_notes : null,
            'collected_at' => $this->collected_at,
            'collector_confirmed_at' => $this->collector_confirmed_at,
            'payer_confirmed_at' => $this->payer_confirmed_at,
            'confirmation_method' => $this->confirmation_method,
            'received_at' => $this->received_at,
            'verified_at' => $this->verified_at,
            'distributed_at' => $this->distributed_at,
            'photos' => CollectionPhotoResource::collection($this->whenLoaded('photos')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
