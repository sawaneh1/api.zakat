<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Mosque */
class MosqueResource extends JsonResource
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
            'location' => $this->location,
            'registration_doc_url' => $this->registration_doc_url,
            'verification_status' => $this->verification_status,
            'verified_at' => $this->verified_at,
            'created_at' => $this->created_at,
        ];
    }
}
