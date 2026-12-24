<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scholarships', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('organization')->nullable();
            $table->string('country', 100)->nullable();
            $table->text('description')->nullable();
            $table->json('degree_levels')->nullable();
            $table->json('eligible_nationalities')->nullable();
            $table->json('academic_fields')->nullable();
            $table->json('eligibility_requirements')->nullable();
            $table->string('funding_type')->nullable();
            $table->json('benefits')->nullable();
            $table->date('application_opening_date')->nullable();
            $table->date('application_deadline')->nullable();
            $table->string('official_application_url', 2048)->nullable();
            $table->text('source_url');
            $table->string('external_id_source', 150)->nullable();
            $table->string('external_id')->nullable();
            $table->string('verification_status')->default('unverified');
            $table->timestamp('last_verified_at')->nullable();
            $table->string('status')->default('pending_verification');
            $table->timestamps();

            $table->unique(['source_url', 'title'], 'scholarships_source_title_unique');
            $table->unique(
                ['external_id_source', 'external_id'],
                'scholarships_external_identity_unique'
            );
            $table->index(['status', 'application_deadline']);
            $table->index(['country', 'status']);
            $table->index('funding_type');
        });

        Schema::create('scholarship_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scholarship_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'scholarship_id']);
            $table->index('scholarship_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scholarship_user');
        Schema::dropIfExists('scholarships');
    }
};
