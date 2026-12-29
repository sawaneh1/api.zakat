<?php

namespace App\Services\Zakat;

use App\Models\Country;

/**
 * Zakat al-Fitr: staple food for every person in the household, due before the
 * Eid al-Fitr prayer. It is a separate duty from yearly Zakat: there is no Nisab,
 * no percentage and no lunar year, so it is never added to it.
 *
 * Each country sets its own food, weight and price. Someone who pays the price is
 * asking the organization to buy that food and give it out for them.
 */
class FitrZakatCalculator
{
    /**
     * @return array{people: int, food: string, kg_per_person: string, total_kg: string, price_per_person: string|null, cash_value: string|null, currency: string}
     */
    public function calculate(Country $country, int $people): array
    {
        $price = $country->fitr_price_per_person;

        return [
            'people' => $people,
            'food' => $country->fitr_food,
            'kg_per_person' => self::trim($country->fitr_kg_per_person),
            'total_kg' => self::trim(bcmul((string) $people, $country->fitr_kg_per_person, 2)),
            'price_per_person' => $price,
            'cash_value' => $price === null ? null : bcmul((string) $people, $price, 2),
            'currency' => $country->currency,
        ];
    }

    /** "10.00" → "10", "7.50" → "7.5". */
    public static function trim(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
