<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\PayoutAccount */
class PayoutAccountResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country_code' => $this->country_code,
            'payee_type' => $this->payee_type,
            'payee_id' => $this->payee_id,
            'payee_name' => $this->when($request->user()?->isAdmin(), fn () => $this->payee()->name()),
            'method' => $this->method,
            'account_name' => $this->account_name,
            // Full numbers are never returned; admins verify against documents.
            'destination' => $this->maskedDestination(),
            'bank_name' => $this->bank_name,
            'status' => $this->status,
            'is_default' => $this->is_default,
            'rejection_reason' => $this->rejection_reason,
            'verified_at' => $this->verified_at,
            'created_at' => $this->created_at,
        ];
    }
}
