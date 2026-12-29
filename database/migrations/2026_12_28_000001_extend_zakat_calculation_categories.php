<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ORIGINAL = ['agriculture', 'livestock_camel', 'livestock_cattle', 'livestock_sheep'];

    private const ADDED = ['treasure', 'fitr'];

    public function up(): void
    {
        Schema::table('zakat_calculations', function (Blueprint $table) {
            // Money other people owe the giver and are expected to pay back.
            $table->decimal('receivables_amount', 15, 2)->default(0)->after('business_assets_amount');
            // The giver's own answer to "have you had this for a lunar year?".
            // Null = not asked. It never changes the computed figures.
            $table->boolean('hawl_complete')->nullable()->after('meets_nisab');
        });

        $this->allowCategories([...self::ORIGINAL, ...self::ADDED]);
    }

    public function down(): void
    {
        DB::table('zakat_calculation_items')->whereIn('category', self::ADDED)->delete();
        $this->allowCategories(self::ORIGINAL);

        Schema::table('zakat_calculations', function (Blueprint $table) {
            $table->dropColumn(['receivables_amount', 'hawl_complete']);
        });
    }

    /** Laravel stores enum() on PostgreSQL as a varchar with a CHECK constraint. */
    private function allowCategories(array $categories): void
    {
        $list = implode(', ', array_map(fn (string $c) => "'{$c}'", $categories));

        DB::statement('ALTER TABLE zakat_calculation_items DROP CONSTRAINT IF EXISTS zakat_calculation_items_category_check');
        DB::statement("ALTER TABLE zakat_calculation_items ADD CONSTRAINT zakat_calculation_items_category_check CHECK (category IN ({$list}))");
    }
};
