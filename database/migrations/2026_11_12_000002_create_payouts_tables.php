<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beneficiary payouts.
 *
 * A "payee" is whoever ultimately receives donated money: an organization
 * (the Council / general fund), a verified mosque, or an approved seeker
 * (user). payee_type is one of organization|mosque|user.
 *
 * Balances are never stored: they are SUM(ledger_entries.amount) per payee.
 * Credits come from completed donations; payouts debit at request time
 * (reserving the money) and are credited back if rejected or failed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            // Provider fee withheld (Jokoor: 1% mobile money / 6.5% card).
            $table->decimal('provider_fee', 15, 2)->default(0)->after('amount');
            // Provider transaction id — needed for refunds and reconciliation.
            $table->string('payment_transaction_id')->nullable()->after('payment_provider_ref');
        });

        Schema::create('payout_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('payee_type', 20);
            $table->uuid('payee_id');
            $table->enum('method', ['wave', 'afrimoney', 'bank']);
            $table->string('account_name');
            $table->string('phone')->nullable();          // wallets (E.164)
            $table->string('bank_name')->nullable();
            $table->text('account_number')->nullable();   // encrypted at rest
            // New/changed accounts must be re-verified by an admin before any
            // money can go to them (protects against account takeover).
            $table->enum('status', ['pending', 'verified', 'rejected', 'disabled'])->default('pending');
            $table->boolean('is_default')->default(false);
            $table->string('rejection_reason')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('provider_recipient_id')->nullable(); // Jokoor rcp_…
            $table->timestamps();

            $table->index(['payee_type', 'payee_id']);
            $table->index('status');
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('payee_type', 20);
            $table->uuid('payee_id');
            $table->foreignUuid('payout_account_id')->constrained('payout_accounts')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3);
            $table->enum('status', [
                'requested',   // waiting for a second person to approve
                'processing',  // sent to Jokoor, awaiting result
                'awaiting_transfer', // approved bank payout, staff must transfer manually
                'completed',
                'failed',
                'rejected',
            ])->default('requested');
            $table->string('provider', 20)->nullable();      // jokoor|manual|fake
            $table->string('provider_ref')->nullable();      // Jokoor rp_… / bank transfer ref
            $table->text('notes')->nullable();
            $table->string('failure_reason')->nullable();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['payee_type', 'payee_id']);
            $table->index('status');
            $table->index('provider_ref');
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('payee_type', 20);
            $table->uuid('payee_id');
            $table->enum('type', [
                'donation',        // + net share of a completed donation
                'refund',          // − reversal of a refunded donation
                'payout',          // − money reserved for a payout
                'payout_reversal', // + payout rejected or failed
            ]);
            $table->decimal('amount', 15, 2);            // signed
            $table->string('currency', 3);
            $table->foreignUuid('donation_id')->nullable()->constrained('donations')->nullOnDelete();
            $table->foreignUuid('payout_id')->nullable()->constrained('payouts')->nullOnDelete();
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index(['payee_type', 'payee_id', 'currency']);
            // One entry of each kind per donation/payout per payee: a retried
            // webhook can never double-credit.
            $table->unique(['type', 'donation_id', 'payee_type', 'payee_id'], 'ledger_donation_unique');
            $table->unique(['type', 'payout_id'], 'ledger_payout_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('payout_accounts');
        Schema::table('donations', function (Blueprint $table) {
            $table->dropColumn(['provider_fee', 'payment_transaction_id']);
        });
    }
};
