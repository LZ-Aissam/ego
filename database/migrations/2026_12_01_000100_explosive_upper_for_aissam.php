<?php

use App\Models\Program;
use App\Models\User;
use App\Services\ProgramRefresher;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    /**
     * Programme 7 jours d'Aïssam rééquilibré pour l'explosivité, sur place (même programme, même cycle, mêmes maxis,
     * charges et lest, pas de nouveau calibrage) : explosif en tête des jours lourds, tractions lestées en vague,
     * marche du fermier. En production, migrate passe avant le seeder : l'exercice est créé ici d'abord.
     */
    public function up(): void
    {
        $programs = User::query()->whereIn('first_name', ['Aïssam', 'Aissam'])->whereNotNull('active_program_id')->get()
            ->map(fn (User $user) => Program::find($user->active_program_id))
            ->filter(fn (?Program $program) => $program && ($program->params['goal'] ?? null) === 'pure'
                && ($program->params['upper_only'] ?? false) && count($program->params['weekdays'] ?? []) === 7);
        if ($programs->isEmpty()) {
            return;                                                         // base neuve (tests) : rien à faire, pas d'exercices
        }

        Artisan::call('db:seed', ['--class' => ExerciseSeeder::class, '--force' => true]);
        // refresh() réécrit aussi la séance du jour pas encore commencée et les suivantes.
        $programs->each(fn (Program $program) => app(ProgramRefresher::class)->refresh($program));
    }

    public function down(): void {}
};
