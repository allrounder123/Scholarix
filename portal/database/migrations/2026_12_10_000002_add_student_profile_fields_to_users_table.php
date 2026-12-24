<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nationality', 100)->nullable();
            $table->string('degree_level', 30)->nullable();
            $table->string('academic_field', 150)->nullable();
            $table->json('country_preferences')->nullable();
            $table->decimal('cgpa', 3, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'nationality',
                'degree_level',
                'academic_field',
                'country_preferences',
                'cgpa',
            ]);
        });
    }
};
