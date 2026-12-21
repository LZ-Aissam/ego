<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Intensité de la douleur signalée (0 à 10), facultative. Rejouable. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('exercise_notes', 'pain_level')) {
            Schema::table('exercise_notes', fn (Blueprint $table) => $table->unsignedTinyInteger('pain_level')->nullable()->after('pain_zone'));
        }
    }

    public function down(): void
    {
        Schema::table('exercise_notes', fn (Blueprint $table) => $table->dropColumn('pain_level'));
    }
};
