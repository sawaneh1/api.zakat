<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('from_admin');
            $table->text('body')->nullable(); // null when only a file was sent
            // On a question: the paper asked for. On an answer: the kind of paper sent.
            $table->string('document_type', 30)->nullable();
            $table->foreignUuid('document_id')->nullable()->constrained('campaign_documents')->nullOnDelete();
            $table->boolean('needs_answer')->default(false);
            $table->timestamp('answered_at')->nullable();
            $table->uuid('reply_to_id')->nullable();
            $table->timestamp('read_at')->nullable(); // by the other side
            $table->timestamp('created_at', 6)->useCurrent();
            $table->index(['campaign_id', 'created_at']);
        });
        Schema::table('campaign_messages', function (Blueprint $table) {
            $table->foreign('reply_to_id')->references('id')->on('campaign_messages')->nullOnDelete();
        });

        // Questions asked before the chat existed become its first messages.
        DB::table('campaign_checks')
            ->join('campaigns', 'campaigns.id', '=', 'campaign_checks.campaign_id')
            ->where('outcome', 'needs_info')
            ->whereNotNull('notes')
            ->orderBy('campaign_checks.created_at')
            ->get(['campaign_checks.*', 'campaigns.status', 'campaigns.review_note'])
            ->each(function (object $check) {
                $open = $check->status === 'needs_info' && $check->review_note === $check->notes;
                DB::table('campaign_messages')->insert([
                    'id' => (string) Str::uuid7(),
                    'campaign_id' => $check->campaign_id,
                    'user_id' => $check->user_id,
                    'from_admin' => true,
                    'body' => $check->notes,
                    'needs_answer' => true,
                    'answered_at' => $open ? null : $check->created_at,
                    'created_at' => $check->created_at,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_messages');
    }
};
