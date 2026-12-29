<?php

namespace App\Http\Requests;

use App\Support\CurrentCountry;
use Illuminate\Foundation\Http\FormRequest;

class CalculateZakatRequest extends FormRequest
{
    /** Guests may calculate Zakat, so this is always authorized. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'currency' => ['nullable', 'string', 'size:3'],

            // --- Monetary wealth (2.5%) ---
            'cash_amount' => ['nullable', 'numeric', 'min:0'],
            'gold_grams' => ['nullable', 'numeric', 'min:0'],
            'silver_grams' => ['nullable', 'numeric', 'min:0'],
            'investments_amount' => ['nullable', 'numeric', 'min:0'],
            'business_assets_amount' => ['nullable', 'numeric', 'min:0'],
            'receivables_amount' => ['nullable', 'numeric', 'min:0'],
            'debts_amount' => ['nullable', 'numeric', 'min:0'],

            // --- Agricultural produce (ushr: 5% / 7.5% / 10%) ---
            'agriculture' => ['nullable', 'array'],
            'agriculture.*.crop' => ['nullable', 'string', 'max:255'],
            // A farmer may know the weight, the value, or both — one is enough.
            'agriculture.*.harvest_value' => ['nullable', 'required_without:agriculture.*.quantity_kg', 'numeric', 'min:0'],
            'agriculture.*.irrigation' => ['required_with:agriculture', 'in:natural,artificial,mixed'],
            'agriculture.*.quantity_kg' => ['nullable', 'numeric', 'min:0'],

            // --- Livestock (in-kind; optional per-head value for cash estimate) ---
            'livestock' => ['nullable', 'array'],
            'livestock.camels' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'livestock.cattle' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'livestock.sheep' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'livestock.camel_value' => ['nullable', 'numeric', 'min:0'],
            'livestock.cattle_value' => ['nullable', 'numeric', 'min:0'],
            'livestock.sheep_value' => ['nullable', 'numeric', 'min:0'],

            // --- Found buried treasure (rikaz, 20%) ---
            'treasure_amount' => ['nullable', 'numeric', 'min:0'],

            // Zakat al-Fitr is a different duty with its own endpoint.
            'fitr' => ['prohibited'],

            // Has the wealth been held for a full lunar year? (stored, not computed on)
            'hawl_complete' => ['nullable', 'boolean'],

            // Only used for guest calculations (ignored when authenticated).
            'guest_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['fitr.prohibited' => 'Zakat al-Fitr is worked out on its own: use /zakat/fitr.'];
    }

    public function currency(): string
    {
        return strtoupper($this->input('currency', app(CurrentCountry::class)->country()->currency));
    }
}
