<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Everything on the platform belongs to one country. The Gambia is the first,
 * and every record that already exists is Gambian.
 */
return new class extends Migration
{
    private const TABLES = [
        'users', 'institutions', 'organizations', 'collection_centers', 'mosques', 'campaigns',
        'nisab_rates', 'zakat_calculations', 'donations', 'cash_payments', 'collection_requests',
        'payout_accounts', 'payouts', 'ledger_entries',
    ];

    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->char('code', 2)->primary(); // ISO 3166-1, e.g. GM
            $table->string('name');
            $table->char('currency', 3);
            $table->string('phone_prefix', 6);
            $table->string('status', 20)->default('preparing'); // preparing | open | paused
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();
        });

        DB::table('countries')->insert([
            'code' => 'GM', 'name' => 'The Gambia', 'currency' => 'GMD', 'phone_prefix' => '+220',
            'status' => 'open', 'opened_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (self::TABLES as $name) {
            // The default only fills existing rows; it is dropped so that new
            // rows must say which country they belong to.
            Schema::table($name, function (Blueprint $table) {
                $table->char('country_code', 2)->default('GM')->index();
                $table->foreign('country_code')->references('code')->on('countries')->restrictOnDelete();
            });
            DB::statement("ALTER TABLE {$name} ALTER COLUMN country_code DROP DEFAULT");
        }

        // Platform-wide actions (e.g. editing a shared lesson) have no country.
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->char('country_code', 2)->nullable()->index();
            $table->foreign('country_code')->references('code')->on('countries')->restrictOnDelete();
        });
        DB::table('audit_logs')->whereNot('action', 'like', 'lesson%')->update(['country_code' => 'GM']);

        // Several countries share a currency (CFA franc), so "one active rate"
        // has to be per country as well.
        DB::statement('DROP INDEX nisab_rates_one_active_per_currency');
        DB::statement(
            'CREATE UNIQUE INDEX nisab_rates_one_active_per_country_currency '
            ."ON nisab_rates (country_code, currency) WHERE status = 'active'"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX nisab_rates_one_active_per_country_currency');
        foreach ([...self::TABLES, 'audit_logs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('country_code'));
        }
        DB::statement(
            'CREATE UNIQUE INDEX nisab_rates_one_active_per_currency '
            ."ON nisab_rates (currency) WHERE status = 'active'"
        );
        Schema::dropIfExists('countries');
    }
};
