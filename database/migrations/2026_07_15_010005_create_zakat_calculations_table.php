<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zakat_calculations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Nullable for guest calculations.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('guest_name')->nullable(); // used when user_id is null
            // Snapshot reference: historical calculations never change when the
            // Nisab is later updated.
            $table->foreignUuid('nisab_rate_id')->constrained('nisab_rates')->restrictOnDelete();
            $table->decimal('cash_amount', 15, 2)->default(0);
            $table->decimal('gold_grams', 12, 4)->default(0);
            $table->decimal('silver_grams', 12, 4)->default(0);
            $table->decimal('investments_amount', 15, 2)->default(0);
            $table->decimal('business_assets_amount', 15, 2)->default(0);
            $table->decimal('debts_amount', 15, 2)->default(0);
            $table->decimal('total_zakatable_amount', 15, 2); // computed
            $table->decimal('zakat_due_amount', 15, 2);       // computed
            $table->boolean('meets_nisab');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zakat_calculations');
    }
};
