<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use App\Models\CampaignCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VerifyCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('moderate', Campaign::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::in(CampaignCheck::METHODS)],
            'notes' => ['required', 'string', 'min:10', 'max:2000'],
            'zakat_eligible' => ['required', 'boolean'],
            'zakat_category' => [
                Rule::requiredIf(fn () => $this->boolean('zakat_eligible')),
                'nullable', Rule::in(Campaign::ZAKAT_CATEGORIES),
            ],
        ];
    }
}
