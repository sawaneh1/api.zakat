<?php

namespace Tests\Unit\Services;

use App\Models\NisabRate;
use App\Services\AuditLogger;
use App\Services\NisabService;
use App\Services\ZakatCalculatorService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ZakatCalculatorServiceTest extends TestCase
{
    private function calculator(): ZakatCalculatorService
    {
        // compute() is pure and never touches the database or the audit logger.
        return new ZakatCalculatorService(new NisabService(new AuditLogger(), new \App\Support\CurrentCountry()));
    }

    private function rate(array $overrides = []): NisabRate
    {
        return new NisabRate(array_merge([
            'currency' => 'GMD',
            'gold_price_per_gram' => '4200.0000',
            'silver_price_per_gram' => '52.0000',
            'nisab_gold_grams' => '87.4800',
            'nisab_silver_grams' => '612.3600',
            'nisab_threshold_amount' => '31842.72', // silver value is the min
            'zakat_rate_percent' => '2.50',
        ], $overrides));
    }

    #[Test]
    public function it_charges_2_5_percent_when_wealth_meets_nisab(): void
    {
        $result = $this->calculator()->compute($this->rate(), [
            'cash_amount' => '50000',
            'debts_amount' => '1000',
        ]);

        // (50000 - 1000) * 2.5%
        $this->assertTrue($result['meets_nisab']);
        $this->assertSame('49000.00', $result['total_zakatable_amount']);
        $this->assertSame('1225.00', $result['zakat_due_amount']);
    }

    #[Test]
    public function it_owes_nothing_when_below_nisab(): void
    {
        $result = $this->calculator()->compute($this->rate(), ['cash_amount' => '1000']);

        $this->assertFalse($result['meets_nisab']);
        $this->assertSame('0.00', $result['zakat_due_amount']);
    }

    #[Test]
    public function it_values_gold_and_silver_grams_against_the_rate(): void
    {
        // 10g gold * 4200 = 42000, 20g silver * 52 = 1040 -> 43040 zakatable.
        $result = $this->calculator()->compute($this->rate(), [
            'gold_grams' => '10',
            'silver_grams' => '20',
        ]);

        $this->assertSame('43040.00', $result['total_zakatable_amount']);
        $this->assertSame('1076.00', $result['zakat_due_amount']);
    }

    #[Test]
    public function it_floors_negative_net_wealth_to_zero(): void
    {
        $result = $this->calculator()->compute($this->rate(), [
            'cash_amount' => '1000',
            'debts_amount' => '5000',
        ]);

        $this->assertSame('0.00', $result['total_zakatable_amount']);
        $this->assertFalse($result['meets_nisab']);
        $this->assertSame('0.00', $result['zakat_due_amount']);
    }

    #[Test]
    public function it_uses_the_exact_threshold_boundary(): void
    {
        // Exactly on the threshold counts as meeting Nisab.
        $result = $this->calculator()->compute($this->rate(), ['cash_amount' => '31842.72']);

        $this->assertTrue($result['meets_nisab']);
    }
}
