<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A purok is not always a plain number: some are named with letters, such
     * as 1-A. Numbers already stored stay as they are.
     */
    public function up(): void
    {
        foreach (['people', 'users'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('purok', 30)->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations. This fails while a purok with letters is stored.
     */
    public function down(): void
    {
        foreach (['people', 'users'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedSmallInteger('purok')->nullable()->change();
            });
        }
    }
};
