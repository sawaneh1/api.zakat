<?php

namespace App\Http\Requests;

use App\Models\NisabRate;
use Illuminate\Foundation\Http\FormRequest;

class CreateNisabRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', NisabRate::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'currency' => ['required', 'string', 'size:3'],
            'gold_price_per_gram' => ['required', 'numeric', 'min:0'],
            'silver_price_per_gram' => ['required', 'numeric', 'min:0'],
            'nisab_gold_grams' => ['nullable', 'numeric', 'min:0'],
            'nisab_silver_grams' => ['nullable', 'numeric', 'min:0'],
            'zakat_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('currency')) {
            $this->merge(['currency' => strtoupper((string) $this->input('currency'))]);
        }
    }
}
