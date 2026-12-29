<?php

namespace App\Services;

use App\Models\NisabRate;
use App\Models\User;
use App\Models\ZakatCalculation;
use App\Services\Zakat\AgricultureZakatCalculator;
use App\Services\Zakat\CategoryResult;
use App\Services\Zakat\FitrZakatCalculator;
use App\Services\Zakat\LivestockZakatCalculator;
use App\Services\Zakat\TreasureZakatCalculator;
use Illuminate\Support\Facades\DB;

/**
 * Orchestrates a full Zakat calculation across every category an individual may
 * owe — monetary wealth (cash/gold/silver/trade/investments), agricultural
 * produce, livestock, found treasure and Zakat al-Fitr — then persists an immutable snapshot.
 *
 * The monetary calculation NEVER hardcodes Nisab values — it always reads the
 * currently ACTIVE nisab_rates row for the requested currency (via NisabService),
 * and the persisted calculation snapshots that rate id so history is immutable.
 */
class ZakatCalculatorService
{
    /** Internal working precision for gram/price multiplication. */
    private const SCALE = 4;

    /** livestock input key => [species, per-head value key] */
    private const LIVESTOCK_KEYS = [
        'camels' => ['camel', 'camel_value'],
        'cattle' => ['cattle', 'cattle_value'],
        'sheep' => ['sheep', 'sheep_value'],
    ];

    public function __construct(private readonly NisabService $nisab)
    {
    }

    /**
     * Read the active Nisab, compute every category present in the input, and
     * persist the header + per-category breakdown as one atomic snapshot.
     *
     * @param  array<string, mixed>  $input
     */
    public function calculateAndRecord(
        array $input,
        string $currency,
        ?User $user = null,
        ?string $guestName = null
    ): ZakatCalculation {
        $rate = $this->nisab->activeRateOrFail($currency);
        $monetary = $this->compute($rate, $input);
        $categories = $this->buildCategoryResults($input);

        return DB::transaction(function () use ($input, $currency, $user, $guestName, $rate, $monetary, $categories) {
            $calculation = ZakatCalculation::create([
                'user_id' => $user?->id,
                // guest_name is only meaningful for anonymous/guest calculations.
                'guest_name' => $user ? null : $guestName,
                'nisab_rate_id' => $rate->id, // immutable snapshot reference
                'cash_amount' => $this->amount($input, 'cash_amount'),
                'gold_grams' => $this->amount($input, 'gold_grams'),
                'silver_grams' => $this->amount($input, 'silver_grams'),
                'investments_amount' => $this->amount($input, 'investments_amount'),
                'business_assets_amount' => $this->amount($input, 'business_assets_amount'),
                'receivables_amount' => $this->amount($input, 'receivables_amount'),
                'debts_amount' => $this->amount($input, 'debts_amount'),
                'total_zakatable_amount' => $monetary['total_zakatable_amount'],
                'zakat_due_amount' => $monetary['zakat_due_amount'],
                'total_due_amount' => 0,
                'meets_nisab' => $monetary['meets_nisab'],
                'hawl_complete' => $input['hawl_complete'] ?? null,
            ]);

            // Grand payable total starts from the monetary category's cash due.
            $grandTotal = $monetary['zakat_due_amount'];

            foreach ($categories as $result) {
                $calculation->items()->create($result->toItemAttributes());
                $grandTotal = bcadd($grandTotal, $result->payableContribution(), 2);
            }

            $calculation->update(['total_due_amount' => $grandTotal]);

            return $calculation;
        });
    }

    /**
     * Build the non-monetary category results (agriculture, livestock,
     * treasure, fitr) present
     * in the input. Currency ($currency) is not needed here — agricultural and
     * livestock nisab are quantity/head based, not price based.
     *
     * @param  array<string, mixed>  $input
     * @return array<int, CategoryResult>
     */
    private function buildCategoryResults(array $input): array
    {
        $results = [];

        $agriculture = new AgricultureZakatCalculator();
        foreach ($input['agriculture'] ?? [] as $crop) {
            $results[] = $agriculture->calculate($crop);
        }

        $livestock = new LivestockZakatCalculator();
        $herd = $input['livestock'] ?? [];
        foreach (self::LIVESTOCK_KEYS as $countKey => [$species, $valueKey]) {
            $count = (int) ($herd[$countKey] ?? 0);
            if ($count <= 0) {
                continue;
            }
            $unitValue = isset($herd[$valueKey]) && $herd[$valueKey] !== null ? (string) $herd[$valueKey] : null;
            // Small camel herds owe SHEEP, so they are priced with the sheep value.
            $sheepValue = isset($herd['sheep_value']) ? (string) $herd['sheep_value'] : null;
            $results[] = $livestock->calculate($species, $count, $unitValue, $sheepValue);
        }

        $treasure = $this->amount($input, 'treasure_amount');
        if (bccomp($treasure, '0', 2) > 0) {
            $results[] = (new TreasureZakatCalculator())->calculate($treasure);
        }

        $people = (int) ($input['fitr']['people'] ?? 0);
        if ($people > 0) {
            $price = isset($input['fitr']['price_per_kg']) ? (string) $input['fitr']['price_per_kg'] : null;
            $results[] = (new FitrZakatCalculator(config('zakat.fitr.kg_per_person')))->calculate($people, $price);
        }

        return $results;
    }

    /**
     * Pure calculation — no database access, no side effects. Unit-tested.
     *
     * @param  array<string, mixed>  $assets
     * @return array{total_zakatable_amount: string, zakat_due_amount: string, meets_nisab: bool}
     */
    public function compute(NisabRate $rate, array $assets): array
    {
        $goldValue = bcmul(
            $this->amount($assets, 'gold_grams'),
            (string) $rate->gold_price_per_gram,
            self::SCALE
        );
        $silverValue = bcmul(
            $this->amount($assets, 'silver_grams'),
            (string) $rate->silver_price_per_gram,
            self::SCALE
        );

        $gross = $this->amount($assets, 'cash_amount');
        $gross = bcadd($gross, $goldValue, self::SCALE);
        $gross = bcadd($gross, $silverValue, self::SCALE);
        $gross = bcadd($gross, $this->amount($assets, 'investments_amount'), self::SCALE);
        $gross = bcadd($gross, $this->amount($assets, 'business_assets_amount'), self::SCALE);

        $gross = bcadd($gross, $this->amount($assets, 'receivables_amount'), self::SCALE);

        $net = bcsub($gross, $this->amount($assets, 'debts_amount'), self::SCALE);

        // Net wealth cannot be negative for Nisab/Zakat purposes.
        if (bccomp($net, '0', self::SCALE) < 0) {
            $net = '0';
        }

        $threshold = (string) $rate->nisab_threshold_amount;
        $meetsNisab = bccomp($net, $threshold, 2) >= 0;

        $zakatDue = '0';
        if ($meetsNisab) {
            // net * (rate_percent / 100)
            $rateFraction = bcdiv((string) $rate->zakat_rate_percent, '100', 6);
            $zakatDue = bcmul($net, $rateFraction, self::SCALE);
        }

        return [
            'total_zakatable_amount' => $this->round2($net),
            'zakat_due_amount' => $this->round2($zakatDue),
            'meets_nisab' => $meetsNisab,
        ];
    }

    /** Normalize a possibly-missing asset input to a numeric string. */
    private function amount(array $assets, string $key): string
    {
        $value = $assets[$key] ?? 0;

        return (string) ($value === '' || $value === null ? 0 : $value);
    }

    /** Half-up rounding to 2 decimals, kept in bcmath to avoid float drift. */
    private function round2(string $number): string
    {
        $delta = str_starts_with($number, '-') ? '-0.005' : '0.005';

        return bcadd($number, $delta, 2);
    }
}
