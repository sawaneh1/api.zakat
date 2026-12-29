<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->string('fitr_food', 60)->default('rice');
            $table->decimal('fitr_kg_per_person', 5, 2)->default(2.5);
            // What the food for one person costs. Null = money is not accepted there.
            $table->decimal('fitr_price_per_person', 12, 2)->nullable();
        });
        DB::table('countries')->where('code', 'GM')->update(['fitr_price_per_person' => 200]);

        // Fixed when the gift is made, so a later price change never alters what is owed.
        Schema::table('donations', function (Blueprint $table) {
            $table->unsignedSmallInteger('fitr_people')->nullable();
            $table->decimal('fitr_food_kg', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('donations', fn (Blueprint $table) => $table->dropColumn(['fitr_people', 'fitr_food_kg']));
        Schema::table('countries', fn (Blueprint $table) => $table->dropColumn(['fitr_food', 'fitr_kg_per_person', 'fitr_price_per_person']));
    }
};
