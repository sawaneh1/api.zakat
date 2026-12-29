<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\LedgerEntry */
class LedgerEntryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country_code' => $this->country_code,
            'type' => $this->type,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'donation_id' => $this->donation_id,
            'payout_id' => $this->payout_id,
            'description' => $this->description,
            'created_at' => $this->created_at,
        ];
    }
}
