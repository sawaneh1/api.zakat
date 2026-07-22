<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->enum('type', ['mosque', 'individual']);
            // Owner is a mosque_admin or individual_seeker user.
            $table->foreignUuid('owner_id')->constrained('users')->cascadeOnDelete();
            // Set only when type = mosque.
            $table->foreignUuid('mosque_id')->nullable()->constrained('mosques')->nullOnDelete();
            $table->string('title');
            $table->text('description');
            $table->enum('category', ['medical', 'education', 'housing', 'general', 'infrastructure', 'other']);
            $table->string('cover_image_url')->nullable();
            $table->decimal('goal_amount', 15, 2);
            // Denormalized running total, updated on each completed donation.
            $table->decimal('raised_amount', 15, 2)->default(0);
            $table->boolean('is_urgent')->default(false);
            $table->enum('status', ['pending', 'active', 'completed', 'rejected', 'closed'])->default('pending');
            // Some campaigns may be sadaqah-only.
            $table->boolean('accepts_zakat')->default(true);
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
