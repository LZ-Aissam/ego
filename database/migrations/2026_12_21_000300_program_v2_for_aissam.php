<?php

use App\Models\Program;
use App\Models\User;
use App\Services\ProgramRefresher;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Programme V2 d'Aïssam, sur place : même programme, mêmes journées (donc même tour du cycle), maxis, charges,
     * lest et historique gardés. La V1 est d'abord copiée dans un programme inactif « · V1 » pour rester consultable.
     * Les isométriques (suspension, maintien en haut de traction) sont créés ici : migrate passe avant le seeder.
     */
    public function up(): void
    {
        $programs = $this->targets()->filter(fn (Program $program) => ($program->params['version'] ?? 1) < 2);
        if ($programs->isEmpty()) {
            return;                                                         // base neuve (tests) : rien à faire
        }

        Artisan::call('db:seed', ['--class' => ExerciseSeeder::class, '--force' => true]);
        $programs->each(function (Program $program) {
            DB::transaction(function () use ($program) {
                $copy = $program->user->programs()->create([
                    'name' => $program->name.' · V1', 'split' => $program->split, 'params' => $program->params, 'copied_from_id' => $program->id,
                ]);
                foreach ($program->days()->with('exercises')->orderBy('position')->get() as $day) {
                    $newDay = $copy->days()->create(['position' => $day->position, 'name' => $day->name, 'type' => $day->type]);
                    foreach ($day->exercises as $line) {
                        $newDay->exercises()->create($line->only(['position', 'exercise_id', 'slot', 'sets', 'reps_min', 'reps_max', 'rest_seconds', 'intent']));
                    }
                }
                $program->update(['params' => [...$program->params, 'version' => 2], 'name' => preg_replace('/( · V2)?$/u', ' · V2', $program->name, 1)]);
            });
            app(ProgramRefresher::class)->refresh($program->fresh());
        });
    }

    /** Retour à la V1 : le contenu de la copie revient dans le programme actif, la copie est supprimée. */
    public function down(): void
    {
        $this->targets()->filter(fn (Program $program) => ($program->params['version'] ?? 1) >= 2)->each(function (Program $program) {
            $copy = Program::where('copied_from_id', $program->id)->where('name', 'like', '% · V1')->latest('id')->first();
            $params = $program->params;
            unset($params['version']);
            $program->update(['params' => $params, 'name' => preg_replace('/ · V2$/u', '', $program->name)]);
            if ($copy) {
                foreach ($program->days()->orderBy('position')->get() as $day) {
                    $source = $copy->days()->where('position', $day->position)->with('exercises')->first();
                    if (! $source) {
                        continue;
                    }
                    $day->update(['name' => $source->name, 'type' => $source->type]);
                    $day->exercises()->delete();
                    foreach ($source->exercises as $line) {
                        $day->exercises()->create($line->only(['position', 'exercise_id', 'slot', 'sets', 'reps_min', 'reps_max', 'rest_seconds', 'intent']));
                    }
                }
                $copy->days()->each(fn ($d) => $d->exercises()->delete());
                $copy->days()->delete();
                $copy->delete();
            }
        });
    }

    private function targets()
    {
        return User::query()->whereIn('first_name', ['Aïssam', 'Aissam'])->whereNotNull('active_program_id')->get()
            ->map(fn (User $user) => Program::with('user')->find($user->active_program_id))
            ->filter(fn (?Program $program) => $program && ($program->params['goal'] ?? null) === 'pure'
                && ($program->params['upper_only'] ?? false) && count($program->params['weekdays'] ?? []) === 7);
    }
};
