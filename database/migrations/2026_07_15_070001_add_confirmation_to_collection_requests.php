<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_requests', function (Blueprint $table) {
            // How the payer confirmed receipt of the goods (fraud control).
            $table->string('confirmation_method')->nullable()->after('payer_confirmed_at'); // otp | signature | reference
            $table->string('confirmation_otp')->nullable()->after('confirmation_method');    // hashed
            $table->timestamp('confirmation_otp_expires_at')->nullable()->after('confirmation_otp');
            $table->text('confirmation_signature')->nullable()->after('confirmation_otp_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('collection_requests', function (Blueprint $table) {
            $table->dropColumn([
                'confirmation_method', 'confirmation_otp',
                'confirmation_otp_expires_at', 'confirmation_signature',
            ]);
        });
    }
};
