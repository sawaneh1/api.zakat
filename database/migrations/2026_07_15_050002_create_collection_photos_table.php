<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Evidence photos of the collected goods (chain of custody / fraud control).
        Schema::create('collection_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('collection_request_id')->constrained('collection_requests')->cascadeOnDelete();
            $table->string('url');
            $table->string('caption')->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index('collection_request_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_photos');
    }
};
