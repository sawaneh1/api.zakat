<?php

namespace App\Services\Zakat;

use App\Models\ZakatCalculationItem;

/**
 * Zakat al-Fitr: one sa' of staple food for every person in the household, due
 * before the Eid al-Fitr prayer. There is no wealth nisab and no rate.
 *
 * It is owed as food. When the giver supplies a price per kg, an approximate
 * cash equivalent is returned as well.
 */
class FitrZakatCalculator
{
    public function __construct(private readonly string $kgPerPerson)
    {
    }

    public function calculate(int $people, ?string $pricePerKg = null): CategoryResult
    {
        $kg = bcmul((string) $people, $this->kgPerPerson, 2);
        $cash = $pricePerKg !== null && bccomp($pricePerKg, '0', 4) > 0
            ? bcadd(bcmul($kg, $pricePerKg, 6), '0.005', 2)
            : null;

        return new CategoryResult(
            category: ZakatCalculationItem::CATEGORY_FITR,
            meetsNisab: $people > 0,
            inputs: ['people' => $people, 'price_per_kg' => $pricePerKg, 'kg_per_person' => $this->kgPerPerson],
            label: 'Zakat al-Fitr',
            dueInKind: self::trim($kg).' kg of staple food',
            cashEquivalent: $cash,
        );
    }

    /** "10.00" → "10", "7.50" → "7.5". */
    public static function trim(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
