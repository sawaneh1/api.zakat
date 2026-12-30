<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Campaign */
class CampaignResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country_code' => $this->country_code,
            'type' => $this->type,
            'mosque_id' => $this->mosque_id,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'cover_image_url' => $this->cover_image_url,
            'goal_amount' => $this->goal_amount,
            'raised_amount' => $this->raised_amount,
            'is_urgent' => $this->is_urgent,
            'status' => $this->status,
            'accepts_zakat' => $this->accepts_zakat,
            // Only in the owner's and the admins' lists.
            'has_unread' => $this->whenHas('has_unread'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
