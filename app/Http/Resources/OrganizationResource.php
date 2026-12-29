<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Organization */
class OrganizationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country_code' => $this->country_code,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'logo_url' => $this->logo_url,
            'email' => $this->email,
            'phone' => $this->phone,
            'website' => $this->website,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'office_hours' => $this->office_hours,
            'services' => $this->services,
            'areas_served' => $this->areas_served,
            'is_default_recipient' => $this->is_default_recipient,
            'accepts_in_kind' => $this->accepts_in_kind,
            'status' => $this->status,
            'centers' => CollectionCenterResource::collection($this->whenLoaded('centers')),
            'centers_count' => $this->whenCounted('centers'),
            'members_count' => $this->whenCounted('members'),
            'verified_at' => $this->when($request->user()?->isAdmin(), $this->verified_at),
            'created_at' => $this->created_at,
        ];
    }
}
