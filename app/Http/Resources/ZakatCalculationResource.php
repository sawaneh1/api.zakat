<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ZakatCalculation */
class ZakatCalculationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nisab_rate_id' => $this->nisab_rate_id,
            'cash_amount' => $this->cash_amount,
            'gold_grams' => $this->gold_grams,
            'silver_grams' => $this->silver_grams,
            'investments_amount' => $this->investments_amount,
            'business_assets_amount' => $this->business_assets_amount,
            'receivables_amount' => $this->receivables_amount,
            'debts_amount' => $this->debts_amount,
            'total_zakatable_amount' => $this->total_zakatable_amount,
            // Monetary category cash due (2.5%).
            'zakat_due_amount' => $this->zakat_due_amount,
            // Grand payable total across ALL categories (monetary + agriculture
            // + any livestock cash-equivalents).
            'total_due_amount' => $this->total_due_amount,
            'meets_nisab' => $this->meets_nisab,
            // false = the giver said a lunar year has not passed yet, so money and
            // livestock Zakat is not due today. Informational only.
            'hawl_complete' => $this->hawl_complete,
            // Per-category breakdown for agriculture, livestock and treasure
            // (and fitr on calculations made before it became a separate duty).
            'items' => ZakatCalculationItemResource::collection($this->whenLoaded('items')),
            'nisab_rate' => new NisabRateResource($this->whenLoaded('nisabRate')),
            'created_at' => $this->created_at,
        ];
    }
}
