<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Training Max séparé du 1RM estimé, et journal de chaque changement d'un max (traçabilité des recalculs). */
return new class extends Migration
{
    public function up(): void
    {
        // Rejouable : sans transaction sur le schéma (MySQL), un premier passage peut s'être arrêté à moitié.
        if (! Schema::hasColumn('exercise_maxes', 'tm_kg')) {
            Schema::table('exercise_maxes', function (Blueprint $table) {
                $table->decimal('tm_kg', 6, 1)->nullable()->after('e1rm_kg');
            });
        }
        if (Schema::hasTable('exercise_max_logs')) {
            return;
        }

        Schema::create('exercise_max_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained();
            $table->decimal('e1rm_before', 6, 1)->nullable();
            $table->decimal('e1rm_after', 6, 1)->nullable();
            $table->decimal('tm_before', 6, 1)->nullable();
            $table->decimal('tm_after', 6, 1)->nullable();
            $table->string('source', 12)->nullable();
            $table->string('reason', 191);
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'exercise_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_max_logs');
        Schema::table('exercise_maxes', fn (Blueprint $table) => $table->dropColumn('tm_kg'));
    }
};
