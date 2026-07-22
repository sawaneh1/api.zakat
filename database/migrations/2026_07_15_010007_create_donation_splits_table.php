<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Child rows created when recipient_type = split, so exact allocation
        // stays traceable.
        Schema::create('donation_splits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('donation_id')->constrained('donations')->cascadeOnDelete();
            $table->enum('target_type', ['council', 'seeker', 'mosque_campaign', 'general_fund']);
            // Points at a campaign or institution depending on target_type; null
            // for undirected targets such as the general fund.
            $table->uuid('target_id')->nullable();
            $table->decimal('amount', 15, 2);
            $table->timestamps();

            $table->index('donation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donation_splits');
    }
};
