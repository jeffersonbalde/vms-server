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
        Schema::create('households', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });

        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();

            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->char('sex', 1)->nullable();
            $table->date('birthdate')->nullable();
            $table->unsignedTinyInteger('recorded_age')->nullable();
            $table->string('contact_number', 30)->nullable();

            $table->foreignId('barangay_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('purok')->nullable();

            $table->unsignedTinyInteger('income_level')->nullable();
            $table->unsignedTinyInteger('education')->nullable();
            $table->unsignedTinyInteger('government_program')->nullable();
            $table->boolean('uses_social_media')->default(false);
            $table->boolean('is_active_voter')->default(true);

            $table->unsignedTinyInteger('affiliation')->nullable()->index();
            $table->boolean('is_leader')->default(false);
            $table->boolean('is_deceased')->default(false);
            $table->boolean('is_placeholder')->default(false);
            $table->timestamp('visited_at')->nullable();
            $table->timestamp('voted_at')->nullable();
            $table->timestamp('consented_at')->nullable();

            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('father_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('mother_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('spouse_id')->nullable()->unique()->constrained('people')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['barangay_id', 'purok']);
            $table->index(['last_name', 'first_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('people');
        Schema::dropIfExists('households');
    }
};
