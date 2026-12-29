<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Set for org_admin and collector users; null for everyone else.
            $table->foreignUuid('organization_id')->nullable()->after('role')
                ->constrained('organizations')->nullOnDelete();
        });

        // Relax the role CHECK constraint so new roles (org_admin, collector, and
        // future ones) can be added without a schema change each time. Validation
        // now lives in FormRequests / the User model constants.
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });

        DB::statement(
            "ALTER TABLE users ADD CONSTRAINT users_role_check "
            ."CHECK (role IN ('donor','mosque_admin','individual_seeker','super_admin'))"
        );
    }
};
