<?php

namespace Tests\Unit\Services;

use App\Services\Zakat\LivestockZakatCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LivestockZakatCalculatorTest extends TestCase
{
    private LivestockZakatCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calc = new LivestockZakatCalculator();
    }

    /** @return array<string, array{int, int}> */
    public static function sheepTable(): array
    {
        return [
            'below nisab' => [39, 0],
            'nisab' => [40, 1],
            'up to 120' => [120, 1],
            '121 -> 2' => [121, 2],
            '200 -> 2' => [200, 2],
            '201 -> 3' => [201, 3],
            '300 -> 3' => [300, 3],
            '400 -> 4' => [400, 4],
            '500 -> 5' => [500, 5],
        ];
    }

    #[Test]
    #[DataProvider('sheepTable')]
    public function sheep_table_is_correct(int $count, int $expected): void
    {
        $this->assertSame($expected, $this->calc->sheep($count)['animals_due']);
    }

    /** @return array<string, array{int, int}> */
    public static function cattleTable(): array
    {
        return [
            'below nisab' => [29, 0],
            '30 -> 1' => [30, 1],
            '40 -> 1' => [40, 1],
            '59 -> 1' => [59, 1],
            '60 -> 2' => [60, 2],
            '70 -> 2' => [70, 2],
            '80 -> 2' => [80, 2],
            '90 -> 3' => [90, 3],
            '100 -> 3' => [100, 3],
        ];
    }

    #[Test]
    #[DataProvider('cattleTable')]
    public function cattle_head_count_is_correct(int $count, int $expected): void
    {
        $this->assertSame($expected, $this->calc->cattle($count)['animals_due']);
    }

    #[Test]
    public function cattle_descriptions_follow_the_thirty_forty_rule(): void
    {
        $this->assertSame("1 tabi' (1yr)", $this->calc->cattle(30)['due_in_kind']);
        $this->assertSame('1 musinnah (2yr)', $this->calc->cattle(40)['due_in_kind']);
        $this->assertSame("2 tabi' (1yr)", $this->calc->cattle(60)['due_in_kind']);
        $this->assertSame("1 tabi' (1yr) + 1 musinnah (2yr)", $this->calc->cattle(70)['due_in_kind']);
        $this->assertSame('2 musinnah (2yr)', $this->calc->cattle(80)['due_in_kind']);
    }

    /** @return array<string, array{int, int, string}> */
    public static function camelTable(): array
    {
        return [
            'below nisab' => [4, 0, 'None'],
            '5 -> 1 sheep' => [5, 1, '1 sheep/goat(s)'],
            '9 -> 1 sheep' => [9, 1, '1 sheep/goat(s)'],
            '10 -> 2 sheep' => [10, 2, '2 sheep/goat(s)'],
            '24 -> 4 sheep' => [24, 4, '4 sheep/goat(s)'],
            '25 -> bint makhad' => [25, 1, '1 bint makhad (1yr she-camel)'],
            '36 -> bint labun' => [36, 1, '1 bint labun (2yr she-camel)'],
            '46 -> hiqqah' => [46, 1, '1 hiqqah (3yr she-camel)'],
            '61 -> jadhaah' => [61, 1, '1 jadhaah (4yr she-camel)'],
            '76 -> 2 bint labun' => [76, 2, '2 bint labun (2yr she-camels)'],
            '91 -> 2 hiqqah' => [91, 2, '2 hiqqah (3yr she-camels)'],
            '120 -> 2 hiqqah' => [120, 2, '2 hiqqah (3yr she-camels)'],
        ];
    }

    #[Test]
    #[DataProvider('camelTable')]
    public function camel_table_is_correct(int $count, int $expectedDue, string $expectedKind): void
    {
        $result = $this->calc->camels($count);
        $this->assertSame($expectedDue, $result['animals_due']);
        $this->assertSame($expectedKind, $result['due_in_kind']);
    }

    #[Test]
    public function camels_above_120_use_the_forty_fifty_rule(): void
    {
        // 121 -> largest coverage is 3x40 -> 3 bint labun
        $this->assertSame('3 bint labun (2yr she-camel)', $this->calc->camels(121)['due_in_kind']);
        // 130 -> 2x40 + 1x50 -> 2 bint labun + 1 hiqqah
        $this->assertSame('2 bint labun (2yr she-camel) + 1 hiqqah (3yr she-camel)', $this->calc->camels(130)['due_in_kind']);
        // 150 -> 3x50 -> 3 hiqqah
        $this->assertSame('3 hiqqah (3yr she-camel)', $this->calc->camels(150)['due_in_kind']);
    }

    #[Test]
    public function it_computes_an_optional_cash_equivalent_from_a_per_head_value(): void
    {
        $result = $this->calc->calculate('sheep', 40, '5000');

        $this->assertSame(1, $result->animalsDue);
        $this->assertSame('5000.00', $result->cashEquivalent);
    }

    #[Test]
    public function small_camel_herds_are_priced_in_sheep_never_in_camels(): void
    {
        // 10 camels owe 2 sheep: 2 x 5,000 — not 2 x 45,000.
        $this->assertSame('10000.00', $this->calc->calculate('camel', 10, '45000', '5000')->cashEquivalent);
        $this->assertNull($this->calc->calculate('camel', 24, '45000')->cashEquivalent);
        $this->assertSame('45000.00', $this->calc->calculate('camel', 25, '45000', '5000')->cashEquivalent);
    }

    #[Test]
    public function it_leaves_cash_equivalent_null_when_no_value_is_given(): void
    {
        $result = $this->calc->calculate('sheep', 40, null);

        $this->assertTrue($result->meetsNisab);
        $this->assertNull($result->cashEquivalent);
    }

    #[Test]
    public function below_nisab_livestock_owes_nothing(): void
    {
        $result = $this->calc->calculate('camel', 4, '10000');

        $this->assertFalse($result->meetsNisab);
        $this->assertNull($result->dueInKind);
        $this->assertNull($result->cashEquivalent);
    }
}
