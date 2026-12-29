<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Payout */
class PayoutResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country_code' => $this->country_code,
            'payee_type' => $this->payee_type,
            'payee_id' => $this->payee_id,
            'payee_name' => $this->payee()->name(),
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'provider' => $this->provider,
            'provider_ref' => $this->provider_ref,
            'notes' => $this->notes,
            'failure_reason' => $this->failure_reason,
            'account' => new PayoutAccountResource($this->whenLoaded('account')),
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester?->name),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver?->name),
            'approved_at' => $this->approved_at,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
        ];
    }
}
