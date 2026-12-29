<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            // Hosted checkout page the donor is sent to (Jokoor Pay). Kept so a
            // client can resume an unfinished payment.
            $table->string('payment_checkout_url', 2048)->nullable()->after('payment_provider_ref');
            // Webhooks look donations up by the provider's checkout id.
            $table->index('payment_provider_ref');
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropIndex(['payment_provider_ref']);
            $table->dropColumn('payment_checkout_url');
        });
    }
};
