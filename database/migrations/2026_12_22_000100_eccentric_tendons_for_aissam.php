<?php

use App\Models\Program;
use App\Models\User;
use App\Services\ProgramRefresher;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Excentriques lents pour les tendons (dips et tractions supination, descente en 4 à 5 s) dans le programme V2
     * d'Aïssam, sur place : même programme, mêmes journées, maxis, charges et lest gardés, même nombre de séries.
     * Rejouable : ProgramRefresher réécrit le contenu d'après le modèle actuel.
     */
    public function up(): void
    {
        User::query()->whereIn('first_name', ['Aïssam', 'Aissam'])->whereNotNull('active_program_id')->get()
            ->map(fn (User $user) => Program::with('user')->find($user->active_program_id))
            ->filter(fn (?Program $program) => $program && ($program->params['goal'] ?? null) === 'pure'
                && ($program->params['upper_only'] ?? false) && count($program->params['weekdays'] ?? []) === 7
                && ($program->params['version'] ?? 1) >= 2)
            ->each(fn (Program $program) => app(ProgramRefresher::class)->refresh($program));
    }

    /** Pas de retour : l'ancien contenu n'existe plus dans le modèle (la V1 reste dans sa copie). */
    public function down(): void {}
};
