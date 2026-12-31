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
        $isAdmin = (bool) $request->user()?->isAdmin();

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
            'can_message' => $this->isUnderReview(),
            'messages' => $this->whenLoaded('messages', fn () => $this->messages->map(fn ($m) => [
                'id' => $m->id,
                'from_admin' => $m->from_admin,
                'body' => $m->body,
                'voice' => $m->voice_path ? ['seconds' => $m->voice_seconds] : null,
                'document_type' => $m->document_type,
                // Null with a document_type on an answer means the owner removed the file.
                'document' => $m->document?->only(['id', 'type', 'original_name', 'mime_type', 'size', 'created_at']),
                'needs_answer' => $m->needs_answer,
                'answered_at' => $m->answered_at,
                'reply_to_id' => $m->reply_to_id,
                'read_at' => $m->read_at,
                'created_at' => $m->created_at,
                // Owners hear from the organization, not from a named reviewer.
                ...($isAdmin ? ['by' => $m->user?->name] : []),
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
