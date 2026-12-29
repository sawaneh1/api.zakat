<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * The private side of a campaign. ONLY for its owner and admins — never return
 * this from a public endpoint.
 *
 * @mixin \App\Models\Campaign
 */
class CampaignReviewResource extends CampaignResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = (bool) $request->user()?->isSuperAdmin();

        return parent::toArray($request) + [
            'review_note' => $this->review_note,
            'can_edit' => $this->isEditableByOwner(),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn ($d) => [
                'id' => $d->id,
                'type' => $d->type,
                'original_name' => $d->original_name,
                'mime_type' => $d->mime_type,
                'size' => $d->size,
                'created_at' => $d->created_at,
            ])),
            // Internal notes and contact details are for admins only.
            $this->mergeWhen($isAdmin, fn () => [
                'zakat_category' => $this->zakat_category,
                'checked_by' => $this->checked_by,
                'checked_at' => $this->checked_at,
                'owner' => $this->whenLoaded('owner', fn () => $this->owner?->only(['id', 'name', 'email', 'phone'])),
                'mosque' => $this->whenLoaded('mosque', fn () => $this->mosque?->only(['id', 'name', 'verification_status'])),
                'checks' => $this->whenLoaded('checks', fn () => $this->checks->map(fn ($c) => [
                    'id' => $c->id,
                    'outcome' => $c->outcome,
                    'method' => $c->method,
                    'notes' => $c->notes,
                    'by' => $c->user?->name,
                    'created_at' => $c->created_at,
                ])),
            ]),
        ];
    }
}
