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
        // Every visit, not only the latest one.
        Schema::create('person_visits', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result', 20);
            $table->timestamp('visited_at');
            $table->text('notes')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->timestamps();

            $table->index(['person_id', 'visited_at']);
        });

        // What a household asked for or is struggling with, until it is resolved.
        Schema::create('person_concerns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained('person_visits')->nullOnDelete();
            $table->string('concern', 30);
            $table->foreignId('noted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('noted_at');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['person_id', 'resolved_at']);
            $table->index(['concern', 'resolved_at']);
        });

        // Each time a voter's affiliation changed, and what it was before.
        Schema::create('affiliation_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('from_affiliation')->nullable();
            $table->unsignedTinyInteger('to_affiliation')->nullable();
            $table->timestamp('changed_at')->index();

            $table->index('person_id');
        });

        Schema::table('people', function (Blueprint $table) {
            $table->date('follow_up_on')->nullable()->after('visited_at')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropIndex(['follow_up_on']);
            $table->dropColumn('follow_up_on');
        });

        Schema::dropIfExists('affiliation_changes');
        Schema::dropIfExists('person_concerns');
        Schema::dropIfExists('person_visits');
    }
};
