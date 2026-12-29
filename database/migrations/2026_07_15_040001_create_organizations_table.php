<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A registered Zakat organization (tenant). Receives/collects Zakat and
        // has its own scoped admin portal, collectors, and collection centers.
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('logo_url')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('website')->nullable();
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->jsonb('office_hours')->nullable();  // [{day, open, close}]
            $table->jsonb('services')->nullable();      // ["zakat_collection", ...]
            $table->jsonb('areas_served')->nullable();  // ["Kanifing", ...]
            // The default institutional recipient (e.g. the Council).
            $table->boolean('is_default_recipient')->default(false);
            $table->boolean('accepts_in_kind')->default(true);
            $table->enum('status', ['pending', 'active', 'rejected', 'suspended'])->default('pending');
            $table->timestamp('verified_at')->nullable();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
