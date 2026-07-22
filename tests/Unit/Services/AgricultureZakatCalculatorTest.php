<?php

namespace Tests\Unit\Services;

use App\Services\Zakat\AgricultureZakatCalculator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AgricultureZakatCalculatorTest extends TestCase
{
    private AgricultureZakatCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calc = new AgricultureZakatCalculator();
    }

    #[Test]
    public function naturally_irrigated_produce_is_charged_ten_percent(): void
    {
        $result = $this->calc->calculate(['harvest_value' => '10000', 'irrigation' => 'natural']);

        $this->assertSame('10', $result->ratePercent);
        $this->assertSame('1000.00', $result->dueAmount);
        $this->assertTrue($result->meetsNisab);
    }

    #[Test]
    public function artificially_irrigated_produce_is_charged_five_percent(): void
    {
        $result = $this->calc->calculate(['harvest_value' => '10000', 'irrigation' => 'artificial']);

        $this->assertSame('5', $result->ratePercent);
        $this->assertSame('500.00', $result->dueAmount);
    }

    #[Test]
    public function mixed_irrigation_is_charged_seven_and_a_half_percent(): void
    {
        $result = $this->calc->calculate(['harvest_value' => '10000', 'irrigation' => 'mixed']);

        $this->assertSame('7.5', $result->ratePercent);
        $this->assertSame('750.00', $result->dueAmount);
    }

    #[Test]
    public function harvest_below_the_653kg_nisab_owes_nothing(): void
    {
        $result = $this->calc->calculate([
            'harvest_value' => '10000',
            'irrigation' => 'natural',
            'quantity_kg' => '100',
        ]);

        $this->assertFalse($result->meetsNisab);
        $this->assertSame('0.00', $result->dueAmount);
    }

    #[Test]
    public function harvest_at_the_nisab_boundary_is_zakatable(): void
    {
        $result = $this->calc->calculate([
            'harvest_value' => '10000',
            'irrigation' => 'natural',
            'quantity_kg' => '653',
        ]);

        $this->assertTrue($result->meetsNisab);
        $this->assertSame('1000.00', $result->dueAmount);
    }
}
