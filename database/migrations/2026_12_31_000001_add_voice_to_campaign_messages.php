<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_messages', function (Blueprint $table) {
            // A spoken message. Kept apart from the documents, because a voice proves nothing.
            $table->string('voice_path')->nullable();
            $table->string('voice_mime', 30)->nullable();
            $table->unsignedSmallInteger('voice_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('campaign_messages', function (Blueprint $table) {
            $table->dropColumn(['voice_path', 'voice_mime', 'voice_seconds']);
        });
    }
};
