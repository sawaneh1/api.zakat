<?php

namespace App\Services\Zakat;

use App\Models\ZakatCalculationItem;

/**
 * Zakat on agricultural produce (ushr). No hawl — due at harvest. Rate depends on
 * irrigation method; nisab is 5 wasq (~653 kg) of the crop (majority view).
 *
 * Pure and side-effect free — unit tested directly.
 */
class AgricultureZakatCalculator
{
    /** Nisab in kilograms (5 wasq ≈ 653 kg). */
    public const NISAB_KG = '653';

    public const IRRIGATION_NATURAL = 'natural';     // rain/river → 10%
    public const IRRIGATION_ARTIFICIAL = 'artificial'; // pumps/bought water → 5%
    public const IRRIGATION_MIXED = 'mixed';          // both → 7.5%

    private const RATES = [
        self::IRRIGATION_NATURAL => '10',
        self::IRRIGATION_ARTIFICIAL => '5',
        self::IRRIGATION_MIXED => '7.5',
    ];

    /**
     * @param  array<string, mixed>  $crop  keys: harvest_value?, irrigation, quantity_kg?, crop?
     */
    public function calculate(array $crop): CategoryResult
    {
        // Value and weight are each optional, but the request guarantees one of them.
        $value = isset($crop['harvest_value']) ? (string) $crop['harvest_value'] : null;
        $irrigation = $crop['irrigation'] ?? self::IRRIGATION_NATURAL;
        $rate = self::RATES[$irrigation] ?? self::RATES[self::IRRIGATION_NATURAL];
        $quantityKg = array_key_exists('quantity_kg', $crop) && $crop['quantity_kg'] !== null
            ? (string) $crop['quantity_kg']
            : null;

        // If a quantity is supplied, enforce the 653 kg nisab; otherwise assume
        // the harvest is zakatable (the giver is calculating because it is).
        $meetsNisab = $quantityKg === null || bccomp($quantityKg, self::NISAB_KG, 4) >= 0;

        $fraction = bcdiv($rate, '100', 6);
        $due = null;
        if ($value !== null) {
            $due = $meetsNisab ? $this->round2(bcmul($value, $fraction, 6)) : '0.00';
        }
        $dueKg = $meetsNisab && $quantityKg !== null
            ? FitrZakatCalculator::trim($this->round2(bcmul($quantityKg, $fraction, 6))).' kg'
            : null;

        return new CategoryResult(
            category: ZakatCalculationItem::CATEGORY_AGRICULTURE,
            meetsNisab: $meetsNisab,
            inputs: $crop,
            label: $crop['crop'] ?? null,
            ratePercent: $rate,
            zakatableAmount: $value !== null ? $this->round2($value) : null,
            dueAmount: $due,
            dueInKind: $dueKg,
        );
    }

    private function round2(string $number): string
    {
        $delta = str_starts_with($number, '-') ? '-0.005' : '0.005';

        return bcadd($number, $delta, 2);
    }
}
