<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per non-monetary zakat category on a calculation (agricultural
        // produce, and each livestock species). The monetary category stays on
        // the zakat_calculations header for backward compatibility.
        Schema::create('zakat_calculation_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('zakat_calculation_id')->constrained('zakat_calculations')->cascadeOnDelete();
            $table->enum('category', [
                'agriculture',
                'livestock_camel',
                'livestock_cattle',
                'livestock_sheep',
            ]);
            $table->string('label')->nullable();       // e.g. crop name
            $table->jsonb('inputs');                    // raw inputs for this category
            $table->boolean('meets_nisab');
            $table->decimal('rate_percent', 5, 2)->nullable();   // 5 / 7.5 / 10; null for livestock
            $table->decimal('zakatable_amount', 15, 2)->nullable(); // produce value; null for livestock
            $table->decimal('due_amount', 15, 2)->nullable();       // cash due (agriculture)
            $table->integer('animals_due')->nullable();             // livestock head count owed
            $table->string('due_in_kind')->nullable();              // e.g. "2 bint labun (2yr she-camels)"
            $table->decimal('cash_equivalent', 15, 2)->nullable();  // optional livestock cash estimate
            $table->timestamp('created_at')->useCurrent();

            $table->index('zakat_calculation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zakat_calculation_items');
    }
};
