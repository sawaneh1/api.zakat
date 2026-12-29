<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A request to give Zakat in kind (livestock, crops, produce), either by
        // pickup (a collector comes) or self-delivery (payer drops off at a center).
        // The row carries the full chain of custody through its status lifecycle.
        Schema::create('collection_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->unique(); // present at delivery / QR payload

            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('collection_center_id')->nullable()->constrained('collection_centers')->nullOnDelete();

            // Payer (nullable = guest).
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('guest_name')->nullable();
            $table->string('contact_phone');
            $table->string('contact_alt')->nullable();
            $table->foreignUuid('zakat_calculation_id')->nullable()->constrained('zakat_calculations')->nullOnDelete();

            $table->enum('method', ['pickup', 'self_delivery']);

            // What is being given: [{category, description, quantity, unit, estimated_value}]
            $table->jsonb('goods');

            // Pickup location (map pin / address / access notes).
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('location_notes')->nullable();
            $table->date('preferred_date')->nullable();
            $table->string('preferred_time_slot')->nullable();
            $table->text('notes')->nullable();

            $table->enum('status', [
                'requested', 'scheduled', 'in_progress', 'collected',
                'received', 'verified', 'distributed', 'cancelled',
            ])->default('requested');

            // Fulfilment / chain of custody.
            $table->foreignUuid('assigned_collector_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scheduled_at')->nullable();
            $table->decimal('estimated_weight', 12, 2)->nullable();  // kg
            $table->decimal('estimated_value', 15, 2)->nullable();   // market value
            $table->text('collector_notes')->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('collector_confirmed_at')->nullable();
            $table->timestamp('payer_confirmed_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('distributed_at')->nullable();

            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index('assigned_collector_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_requests');
    }
};
