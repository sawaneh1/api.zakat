<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Zakat al-Fitr is its own duty: its own donation type, and never inside a yearly Zakat total. */
return new class extends Migration
{
    public function up(): void
    {
        $this->allowTypes(['zakat', 'sadaqah', 'fitr']);
        $this->moveFitrOutOfTotals('-');
    }

    public function down(): void
    {
        // Fails on purpose if Fitr donations exist: relabelling them would falsify records.
        $this->allowTypes(['zakat', 'sadaqah']);
        $this->moveFitrOutOfTotals('+');
    }

    private function allowTypes(array $types): void
    {
        $list = implode(', ', array_map(fn (string $t) => "'{$t}'", $types));

        DB::statement('ALTER TABLE donations DROP CONSTRAINT IF EXISTS donations_donation_type_check');
        DB::statement("ALTER TABLE donations ADD CONSTRAINT donations_donation_type_check CHECK (donation_type IN ({$list}))");
    }

    private function moveFitrOutOfTotals(string $sign): void
    {
        DB::statement("UPDATE zakat_calculations c SET total_due_amount = c.total_due_amount {$sign} f.cash
            FROM (SELECT zakat_calculation_id, SUM(cash_equivalent) AS cash FROM zakat_calculation_items
                  WHERE category = 'fitr' AND cash_equivalent IS NOT NULL GROUP BY zakat_calculation_id) f
            WHERE f.zakat_calculation_id = c.id");
    }
};
