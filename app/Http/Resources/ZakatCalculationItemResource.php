<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ZakatCalculationItem */
class ZakatCalculationItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'category' => $this->category,
            'label' => $this->label,
            'meets_nisab' => $this->meets_nisab,
            'rate_percent' => $this->rate_percent,
            'zakatable_amount' => $this->zakatable_amount,
            'due_amount' => $this->due_amount,
            'animals_due' => $this->animals_due,
            'due_in_kind' => $this->due_in_kind,
            'cash_equivalent' => $this->cash_equivalent,
            'inputs' => $this->inputs,
        ];
    }
}
