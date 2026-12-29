<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            // Set when recipient_type = organization.
            $table->foreignUuid('organization_id')->nullable()->after('campaign_id')->constrained()->restrictOnDelete();
        });
        $this->allowRecipients(['council', 'seeker', 'mosque_campaign', 'split', 'general_fund', 'organization']);
    }

    public function down(): void
    {
        DB::table('donations')->where('recipient_type', 'organization')->update(['recipient_type' => 'council']);
        $this->allowRecipients(['council', 'seeker', 'mosque_campaign', 'split', 'general_fund']);
        Schema::table('donations', fn (Blueprint $table) => $table->dropConstrainedForeignId('organization_id'));
    }

    /** @param  array<int, string>  $types */
    private function allowRecipients(array $types): void
    {
        $list = "'".implode("','", $types)."'";
        DB::statement('ALTER TABLE donations DROP CONSTRAINT IF EXISTS donations_recipient_type_check');
        DB::statement("ALTER TABLE donations ADD CONSTRAINT donations_recipient_type_check CHECK (recipient_type IN ({$list}))");
    }
};
