<?php

namespace App\Http\Resources;

use App\Models\Country;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Country */
class CountryResource extends JsonResource
{
    /** @var array<string, mixed>|null */
    private ?array $checklist = null;

    /** @param  array<string, mixed>  $checklist */
    public function withChecklist(array $checklist): static
    {
        $this->checklist = $checklist;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'currency' => $this->currency,
            'phone_prefix' => $this->phone_prefix,
            'status' => $this->status,
            'checklist' => $this->when($this->checklist !== null, $this->checklist),
        ];
    }
}
