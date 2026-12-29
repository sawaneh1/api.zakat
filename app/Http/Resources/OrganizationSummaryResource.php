<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Directory/list shape for organizations.
 *
 * @mixin \App\Models\Organization
 */
class OrganizationSummaryResource extends JsonResource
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
            'logo_url' => $this->logo_url,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'phone' => $this->phone,
            'services' => $this->services,
            'areas_served' => $this->areas_served,
            'is_default_recipient' => $this->is_default_recipient,
            'accepts_in_kind' => $this->accepts_in_kind,
            'status' => $this->status,
        ];
    }
}
