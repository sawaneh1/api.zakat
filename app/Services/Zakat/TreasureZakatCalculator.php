<?php

namespace App\Services\Zakat;

use App\Models\ZakatCalculationItem;

/**
 * Rikaz (buried treasure that is found): one fifth is due immediately, with no
 * nisab and no lunar year (majority view; Sahih al-Bukhari 1499).
 */
class TreasureZakatCalculator
{
    public const RATE = '20';

    public function calculate(string $value): CategoryResult
    {
        $due = bcadd(bcmul($value, '0.2', 6), '0.005', 2);

        return new CategoryResult(
            category: ZakatCalculationItem::CATEGORY_TREASURE,
            meetsNisab: true,
            inputs: ['value' => $value],
            label: 'Found treasure',
            ratePercent: self::RATE,
            zakatableAmount: bcadd($value, '0', 2),
            dueAmount: $due,
        );
    }
}
