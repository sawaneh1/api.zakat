<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\NisabRate */
class NisabRateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country_code' => $this->country_code,
            'currency' => $this->currency,
            'gold_price_per_gram' => $this->gold_price_per_gram,
            'silver_price_per_gram' => $this->silver_price_per_gram,
            'nisab_gold_grams' => $this->nisab_gold_grams,
            'nisab_silver_grams' => $this->nisab_silver_grams,
            'nisab_threshold_amount' => $this->nisab_threshold_amount,
            'zakat_rate_percent' => $this->zakat_rate_percent,
            'source' => $this->source,
            'status' => $this->status,
            'effective_from' => $this->effective_from,
            'effective_to' => $this->effective_to,
            'created_at' => $this->created_at,
        ];
    }
}
