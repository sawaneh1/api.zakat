<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CashPayment */
class CashPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country_code' => $this->country_code,
            'receipt_number' => $this->receipt_number,
            'organization_id' => $this->organization_id,
            'received_by' => $this->received_by,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'payment_location' => $this->payment_location,
            'notes' => $this->notes,
            'received_at' => $this->received_at,
            'donation' => new DonationResource($this->whenLoaded('donation')),
            'created_at' => $this->created_at,
        ];
    }
}
