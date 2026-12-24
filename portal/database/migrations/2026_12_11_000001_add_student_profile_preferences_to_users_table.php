<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('education_level', 30)->nullable();
            $table->string('specific_degree', 150)->nullable();
            $table->json('preferred_degree_levels')->nullable();
            $table->json('preferred_funding_types')->nullable();
            $table->string('language_test', 30)->nullable();
            $table->string('language_test_status', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'education_level',
                'specific_degree',
                'preferred_degree_levels',
                'preferred_funding_types',
                'language_test',
                'language_test_status',
            ]);
        });
    }
};
