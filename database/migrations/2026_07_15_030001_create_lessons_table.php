<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Admin-authored educational content about Zakat (articles / lessons).
        Schema::create('lessons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('slug')->unique();
            $table->enum('category', [
                'basics', 'nisab', 'calculation', 'livestock',
                'agriculture', 'recipients', 'general', 'other',
            ])->default('general');
            $table->text('excerpt')->nullable();   // short summary for lists
            $table->longText('body');              // main content (markdown)
            $table->longText('notes')->nullable(); // extra notes / references
            $table->boolean('is_published')->default(false);
            $table->integer('position')->default(0); // manual ordering
            $table->timestamp('published_at')->nullable();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_published', 'category']);
            $table->index('position');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lessons');
    }
};
