<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Null = guest donation.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            // Optional, only used if user_id is null and donor chose not to be anonymous.
            $table->string('guest_name')->nullable();
            // If true, never show name anywhere (even to the campaign owner).
            $table->boolean('is_anonymous')->default(false);
            $table->enum('donation_type', ['zakat', 'sadaqah']);
            // Set only when donation_type = zakat.
            $table->foreignUuid('zakat_calculation_id')->nullable()
                ->constrained('zakat_calculations')->nullOnDelete();
            // general_fund = undirected sadaqah (only valid for sadaqah).
            $table->enum('recipient_type', ['council', 'seeker', 'mosque_campaign', 'split', 'general_fund']);
            // Set when recipient_type = seeker or mosque_campaign.
            $table->foreignUuid('campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('currency');
            $table->enum('payment_method', [
                'qmoney', 'wave', 'afromoney', 'yoona', 'nafa_wallet', 'card', 'bank_transfer',
            ]);
            $table->string('payment_provider_ref')->nullable(); // gateway transaction id
            $table->enum('status', ['pending', 'completed', 'failed', 'refunded'])->default('pending');
            $table->boolean('is_recurring')->default(false);
            $table->timestamps();

            $table->index('donation_type');
            $table->index('recipient_type');
            $table->index('status');
            $table->index('payment_method');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donations');
    }
};
