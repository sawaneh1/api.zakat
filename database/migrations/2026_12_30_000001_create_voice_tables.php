<?php

use App\Services\VoiceService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_phrases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The app finds a recording by the exact English sentence, so a changed
            // sentence falls back to English until someone records it again.
            $table->string('english', 500)->unique();
            $table->string('page', 30);
            $table->string('emoji', 16)->nullable();
            $table->integer('position')->default(0);
            $table->boolean('is_custom')->default(false); // a word an admin added
            $table->boolean('is_active')->default(true);  // false when the app stopped using it
            $table->timestamps();
            $table->index(['page', 'position']);
        });

        Schema::create('voice_recordings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('voice_phrase_id')->constrained('voice_phrases')->cascadeOnDelete();
            $table->string('language', 20);
            $table->string('words', 1000)->nullable();
            $table->string('file', 60)->nullable()->unique();
            $table->boolean('is_published')->default(false);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['voice_phrase_id', 'language']);
        });

        app(VoiceService::class)->sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('voice_recordings');
        Schema::dropIfExists('voice_phrases');
    }
};
