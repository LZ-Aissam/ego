<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Répétitions en réserve (RIR) des séries lourdes et qualité de vitesse des séries explosives. Rejouable. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('workout_sets', 'rir')) {
            Schema::table('workout_sets', fn (Blueprint $table) => $table->unsignedTinyInteger('rir')->nullable()->after('effort'));
        }
        if (! Schema::hasColumn('workout_sets', 'speed')) {
            Schema::table('workout_sets', fn (Blueprint $table) => $table->string('speed', 10)->nullable()->after('rir'));
        }
    }

    public function down(): void
    {
        Schema::table('workout_sets', fn (Blueprint $table) => $table->dropColumn(['rir', 'speed']));
    }
};
