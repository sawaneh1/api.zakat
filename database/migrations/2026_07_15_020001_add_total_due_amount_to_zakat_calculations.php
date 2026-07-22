<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('zakat_calculations', function (Blueprint $table) {
            // Grand total payable in currency across ALL categories: monetary due
            // + agricultural due + any livestock cash-equivalents. The existing
            // zakat_due_amount continues to hold the monetary category only.
            $table->decimal('total_due_amount', 15, 2)->default(0)->after('zakat_due_amount');
        });
    }

    public function down(): void
    {
        Schema::table('zakat_calculations', function (Blueprint $table) {
            $table->dropColumn('total_due_amount');
        });
    }
};
