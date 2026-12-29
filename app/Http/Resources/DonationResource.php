<?php

namespace App\Http\Resources;

use App\Services\Zakat\FitrZakatCalculator;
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
            'country_code' => $this->country_code,
            // Never leak a real name for anonymous donations. displayName()
            // returns "Anonymous" whenever is_anonymous is true.
            'donor_name' => $this->displayName(),
            'is_anonymous' => $this->is_anonymous,
            'donation_type' => $this->donation_type,
            'recipient_type' => $this->recipient_type,
            'campaign_id' => $this->campaign_id,
            'organization_id' => $this->organization_id,
            // Null when the donor named no one, or the relation was not loaded.
            'recipient_name' => $this->resource->relationLoaded('organization') ? $this->organization?->name : null,
            'zakat_calculation_id' => $this->zakat_calculation_id,
            // Zakat al-Fitr only: how many people it is for, and the food owed for them.
            'fitr_people' => $this->fitr_people,
            'fitr_food_kg' => $this->fitr_food_kg === null ? null : FitrZakatCalculator::trim($this->fitr_food_kg),
            'amount' => $this->amount,
            'currency' => $this->currency,
            'payment_method' => $this->payment_method,
            'status' => $this->status,
            // Hosted checkout to send the donor to. Only while unpaid; null for
            // gateways that complete instantly.
            'payment_url' => $this->status === \App\Models\Donation::STATUS_PENDING ? $this->payment_checkout_url : null,
            'is_recurring' => $this->is_recurring,
            'splits' => DonationSplitResource::collection($this->whenLoaded('splits')),
            'receipt_url' => URL::signedRoute('donations.receipt', ['donation' => $this->id]),
            'created_at' => $this->created_at,
        ];
    }
}
