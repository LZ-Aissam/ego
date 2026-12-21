<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Nutrition du jour : protéines (g) et compléments pris ; compléments suivis par joueur. Rejouable. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nutrition_logs')) {
            Schema::create('nutrition_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->date('date');
                $table->unsignedSmallInteger('protein_g')->default(0);
                $table->json('protein_entries')->nullable();
                $table->json('taken')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'date']);
            });
        }
        if (! Schema::hasColumn('users', 'supplements')) {
            Schema::table('users', fn (Blueprint $table) => $table->json('supplements')->nullable());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_logs');
        if (Schema::hasColumn('users', 'supplements')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('supplements'));
        }
    }
};
