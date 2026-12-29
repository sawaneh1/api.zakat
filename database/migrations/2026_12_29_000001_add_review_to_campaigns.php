<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BEFORE = ['pending', 'active', 'completed', 'rejected', 'closed'];

    private const ADDED = ['needs_info', 'verified'];

    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            // First pair of eyes. verified_by stays the second one (the approver).
            $table->foreignUuid('checked_by')->nullable()->after('verified_by')->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable()->after('checked_by');
            // Which of the eight Qur'anic groups (9:60) the person belongs to.
            $table->string('zakat_category', 30)->nullable()->after('accepts_zakat');
            // Message shown to the owner when more is needed or on refusal.
            $table->text('review_note')->nullable()->after('checked_at');
        });
        $this->allowStatuses([...self::BEFORE, ...self::ADDED]);

        Schema::create('campaign_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('original_name');
            $table->string('path'); // on the private disk, never a public URL
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index('campaign_id');
        });

        // Append-only history of every review step.
        Schema::create('campaign_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('outcome', 20); // verified | needs_info | approved | rejected | resubmitted
            $table->string('method', 20)->nullable(); // documents | phone | visit
            $table->text('notes')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->index('campaign_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_checks');
        Schema::dropIfExists('campaign_documents');
        DB::table('campaigns')->whereIn('status', self::ADDED)->update(['status' => 'pending']);
        $this->allowStatuses(self::BEFORE);
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_by');
            $table->dropColumn(['checked_at', 'zakat_category', 'review_note']);
        });
    }

    private function allowStatuses(array $statuses): void
    {
        $list = implode(', ', array_map(fn (string $s) => "'{$s}'", $statuses));
        DB::statement('ALTER TABLE campaigns DROP CONSTRAINT IF EXISTS campaigns_status_check');
        DB::statement("ALTER TABLE campaigns ADD CONSTRAINT campaigns_status_check CHECK (status IN ({$list}))");
    }
};
