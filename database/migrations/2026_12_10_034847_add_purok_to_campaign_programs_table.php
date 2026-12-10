<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Empty means the program is for the whole barangay.
        Schema::table('campaign_programs', function (Blueprint $table) {
            $table->string('purok', 30)->nullable()->after('barangay_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('campaign_programs', function (Blueprint $table) {
            $table->dropColumn('purok');
        });
    }
};
