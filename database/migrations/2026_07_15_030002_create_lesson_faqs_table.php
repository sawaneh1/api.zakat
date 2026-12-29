<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Question/answer pairs. Attached to a lesson, or standalone (lesson_id
        // null) to power a general Zakat FAQ screen.
        Schema::create('lesson_faqs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lesson_id')->nullable()->constrained('lessons')->cascadeOnDelete();
            $table->string('question');
            $table->longText('answer');
            $table->boolean('is_published')->default(true);
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->index(['lesson_id', 'position']);
            $table->index('is_published');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_faqs');
    }
};
