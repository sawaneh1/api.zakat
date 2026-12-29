<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const WITH_CASH = "'qmoney','wave','afromoney','yoona','nafa_wallet','card','bank_transfer','cash'";
    private const WITHOUT_CASH = "'qmoney','wave','afromoney','yoona','nafa_wallet','card','bank_transfer'";

    public function up(): void
    {
        // Add "cash" as a valid payment method so staff-recorded cash donations
        // sit alongside online payments (and appear in the same reports).
        DB::statement('ALTER TABLE donations DROP CONSTRAINT IF EXISTS donations_payment_method_check');
        DB::statement(
            'ALTER TABLE donations ADD CONSTRAINT donations_payment_method_check '
            .'CHECK (payment_method IN ('.self::WITH_CASH.'))'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE donations DROP CONSTRAINT IF EXISTS donations_payment_method_check');
        DB::statement(
            'ALTER TABLE donations ADD CONSTRAINT donations_payment_method_check '
            .'CHECK (payment_method IN ('.self::WITHOUT_CASH.'))'
        );
    }
};
