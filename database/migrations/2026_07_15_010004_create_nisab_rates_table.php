<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nisab_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('currency'); // e.g. GMD, USD
            $table->decimal('gold_price_per_gram', 15, 4);
            $table->decimal('silver_price_per_gram', 15, 4);
            $table->decimal('nisab_gold_grams', 12, 4);    // standard 87.48g, admin-editable
            $table->decimal('nisab_silver_grams', 12, 4);  // standard 612.36g, admin-editable
            $table->decimal('nisab_threshold_amount', 15, 2); // computed: min(gold value, silver value)
            $table->decimal('zakat_rate_percent', 5, 2)->default(2.5);
            $table->enum('source', ['manual', 'auto_fetched']);
            $table->enum('status', ['active', 'superseded', 'pending_review']);
            $table->timestamp('effective_from')->nullable(); // set only once status = active
            $table->timestamp('effective_to')->nullable();
            // Admin who approved/created it; null while still pending_review.
            $table->foreignUuid('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['currency', 'status']);
        });

        // Enforce "only ONE active row per currency" at the database level via a
        // partial unique index. The service layer enforces this too, but this is
        // the last line of defense against a race condition.
        DB::statement(
            'CREATE UNIQUE INDEX nisab_rates_one_active_per_currency '
            ."ON nisab_rates (currency) WHERE status = 'active'"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('nisab_rates');
    }
};
