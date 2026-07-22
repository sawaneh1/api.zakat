<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/** @mixin \App\Models\Donation */
class DonationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // Never leak a real name for anonymous donations. displayName()
            // returns "Anonymous" whenever is_anonymous is true.
            'donor_name' => $this->displayName(),
            'is_anonymous' => $this->is_anonymous,
            'donation_type' => $this->donation_type,
            'recipient_type' => $this->recipient_type,
            'campaign_id' => $this->campaign_id,
            'zakat_calculation_id' => $this->zakat_calculation_id,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'payment_method' => $this->payment_method,
            'status' => $this->status,
            'is_recurring' => $this->is_recurring,
            'splits' => DonationSplitResource::collection($this->whenLoaded('splits')),
            'receipt_url' => URL::signedRoute('donations.receipt', ['donation' => $this->id]),
            'created_at' => $this->created_at,
        ];
    }
}
