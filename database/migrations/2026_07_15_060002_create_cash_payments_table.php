<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The receipt record for a cash donation taken in person by staff. The
        // money itself is a Donation (payment_method = cash); this row captures
        // who received it, where, when, and the receipt number.
        Schema::create('cash_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('donation_id')->unique()->constrained('donations')->cascadeOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('received_by')->constrained('users')->restrictOnDelete();
            $table->string('receipt_number')->unique();
            $table->decimal('amount', 15, 2);
            $table->string('currency');
            $table->string('payment_location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->index('organization_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_payments');
    }
};
