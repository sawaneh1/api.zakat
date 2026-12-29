<?php

namespace App\Services\Zakat;

use App\Models\ZakatCalculationItem;
use InvalidArgumentException;

/**
 * Zakat on grazing (sa'ima) livestock, paid in-kind on the classical threshold
 * tables. Requires the animals to have been held a full lunar year and to graze
 * freely for most of it — those conditions are the giver's to attest.
 *
 * Each species has its own nisab: camels 5, cattle 30, sheep/goats 40. Output is
 * a count of head owed plus a human-readable in-kind description; an optional
 * per-head market value yields an (approximate) cash equivalent.
 *
 * Pure and side-effect free — unit tested directly against the fiqh tables.
 */
class LivestockZakatCalculator
{
    public const NISAB_CAMEL = 5;
    /** Up to this many camels, Zakat is owed in sheep rather than camels. */
    public const CAMEL_PAID_IN_SHEEP_MAX = 24;
    public const NISAB_CATTLE = 30;
    public const NISAB_SHEEP = 40;

    private const CATEGORIES = [
        'camel' => ZakatCalculationItem::CATEGORY_LIVESTOCK_CAMEL,
        'cattle' => ZakatCalculationItem::CATEGORY_LIVESTOCK_CATTLE,
        'sheep' => ZakatCalculationItem::CATEGORY_LIVESTOCK_SHEEP,
    ];

    /**
     * @param  'camel'|'cattle'|'sheep'  $species
     * @param  string|null  $unitValue  market value of one head of this species
     * @param  string|null  $sheepValue  value of one sheep, for camel herds that owe sheep
     */
    public function calculate(string $species, int $count, ?string $unitValue = null, ?string $sheepValue = null): CategoryResult
    {
        $due = match ($species) {
            'camel' => $this->camels($count),
            'cattle' => $this->cattle($count),
            'sheep' => $this->sheep($count),
            default => throw new InvalidArgumentException("Unknown livestock species [{$species}]."),
        };

        $meetsNisab = $due['animals_due'] > 0;

        // Approximate cash equivalent: head owed × supplied per-head value.
        // 5–24 camels owe sheep, so the camel price must never be used for them.
        $priceOfOne = $species === 'camel' && $count <= self::CAMEL_PAID_IN_SHEEP_MAX ? $sheepValue : $unitValue;
        $cashEquivalent = null;
        if ($meetsNisab && $priceOfOne !== null && $priceOfOne !== '') {
            $cashEquivalent = bcadd(bcmul((string) $due['animals_due'], $priceOfOne, 2), '0', 2);
        }

        return new CategoryResult(
            category: self::CATEGORIES[$species],
            meetsNisab: $meetsNisab,
            inputs: ['count' => $count, 'unit_value' => $unitValue],
            label: $species,
            animalsDue: $due['animals_due'],
            dueInKind: $meetsNisab ? $due['due_in_kind'] : null,
            cashEquivalent: $cashEquivalent,
        );
    }

    /**
     * @return array{animals_due: int, due_in_kind: string}
     */
    public function sheep(int $n): array
    {
        $due = match (true) {
            $n < self::NISAB_SHEEP => 0,
            $n <= 120 => 1,
            $n <= 200 => 2,
            $n <= 300 => 3,
            default => intdiv($n, 100), // +1 per 100 beyond 300
        };

        return [
            'animals_due' => $due,
            'due_in_kind' => $due > 0 ? "{$due} sheep/goat(s)" : 'None',
        ];
    }

    /**
     * @return array{animals_due: int, due_in_kind: string}
     */
    public function cattle(int $n): array
    {
        if ($n < self::NISAB_CATTLE) {
            return ['animals_due' => 0, 'due_in_kind' => 'None'];
        }
        if ($n < 40) {
            return ['animals_due' => 1, 'due_in_kind' => "1 tabi' (1yr)"];
        }
        if ($n < 60) {
            return ['animals_due' => 1, 'due_in_kind' => '1 musinnah (2yr)'];
        }

        // From 60: assess the largest multiple of 10 not exceeding n as a
        // combination of 30s (tabi') and 40s (musinnah), preferring more musinnah.
        $base = intdiv($n, 10) * 10;
        [$tabi, $musinnah] = $this->splitInto($base, 30, 40);

        return [
            'animals_due' => $tabi + $musinnah,
            'due_in_kind' => $this->describe([
                "tabi' (1yr)" => $tabi,
                'musinnah (2yr)' => $musinnah,
            ]),
        ];
    }

    /**
     * @return array{animals_due: int, due_in_kind: string}
     */
    public function camels(int $n): array
    {
        // 5–24: in-kind is SHEEP, one per full 5 head.
        if ($n < self::NISAB_CAMEL) {
            return ['animals_due' => 0, 'due_in_kind' => 'None'];
        }
        if ($n <= self::CAMEL_PAID_IN_SHEEP_MAX) {
            $sheep = intdiv($n, 5);

            return ['animals_due' => $sheep, 'due_in_kind' => "{$sheep} sheep/goat(s)"];
        }

        $single = [
            35 => "1 bint makhad (1yr she-camel)",
            45 => '1 bint labun (2yr she-camel)',
            60 => '1 hiqqah (3yr she-camel)',
            75 => "1 jadhaah (4yr she-camel)",
        ];
        foreach ($single as $ceiling => $label) {
            if ($n <= $ceiling) {
                return ['animals_due' => 1, 'due_in_kind' => $label];
            }
        }
        if ($n <= 90) {
            return ['animals_due' => 2, 'due_in_kind' => '2 bint labun (2yr she-camels)'];
        }
        if ($n <= 120) {
            return ['animals_due' => 2, 'due_in_kind' => '2 hiqqah (3yr she-camels)'];
        }

        // Above 120: one bint labun per 40 and one hiqqah per 50; assess the
        // largest coverage not exceeding n, preferring more hiqqah.
        [$labun, $hiqqah] = $this->splitInto($n, 40, 50);

        return [
            'animals_due' => $labun + $hiqqah,
            'due_in_kind' => $this->describe([
                'bint labun (2yr she-camel)' => $labun,
                'hiqqah (3yr she-camel)' => $hiqqah,
            ]),
        ];
    }

    /**
     * Decompose `target` into non-negative multiples a*$small + b*$big that
     * maximize covered value without exceeding target, preferring more of the
     * larger unit on ties.
     *
     * @return array{0: int, 1: int}  [countOfSmall, countOfBig]
     */
    private function splitInto(int $target, int $small, int $big): array
    {
        $bestCover = -1;
        $bestSmall = 0;
        $bestBig = 0;

        for ($b = 0; $b <= intdiv($target, $big); $b++) {
            $a = intdiv($target - $big * $b, $small);
            $cover = $small * $a + $big * $b;
            if ($cover > $bestCover || ($cover === $bestCover && $b > $bestBig)) {
                $bestCover = $cover;
                $bestSmall = $a;
                $bestBig = $b;
            }
        }

        return [$bestSmall, $bestBig];
    }

    /**
     * @param  array<string, int>  $parts  label => count
     */
    private function describe(array $parts): string
    {
        $pieces = [];
        foreach ($parts as $label => $count) {
            if ($count > 0) {
                $pieces[] = "{$count} {$label}";
            }
        }

        return $pieces === [] ? 'None' : implode(' + ', $pieces);
    }
}
