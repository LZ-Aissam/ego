<?php

use App\Game\StrengthMath;
use App\Models\ExerciseMax;
use App\Models\ExerciseMaxLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * V2 : sur les max réglés par la vague, le « cran de fin de vague » avait été ajouté au 1RM estimé (77,8 au couché
 * pour 62,5 × 6 = 75). On garde le Training Max tel qu'il était (mêmes charges prescrites) et on recalcule le 1RM
 * estimé sur les séries réellement faites (1 à 10 répétitions, poids du corps de la séance). Tout est journalisé.
 */
return new class extends Migration
{
    private const REASON = 'V2 : 1RM recalculé sur les séries réelles, TM conservé';

    public function up(): void
    {
        ExerciseMax::with('exercise')->where('source', 'wave')->whereNull('tm_kg')->get()->each(function (ExerciseMax $max) {
            $user = DB::table('users')->where('id', $max->user_id)->first(['weight_kg']);
            $honest = DB::table('workout_sets')->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
                ->where('workouts.user_id', $max->user_id)->where('workout_sets.exercise_id', $max->exercise_id)
                ->get(['workout_sets.weight_kg', 'workout_sets.reps', 'workouts.bodyweight_kg'])
                ->map(fn ($s) => StrengthMath::e1rm(
                    StrengthMath::totalLoad((float) $s->weight_kg, $max->exercise->is_bodyweight ? (float) ($s->bodyweight_kg ?? $user->weight_kg ?? 0) : null),
                    (int) $s->reps,
                ))->filter()->max();

            ExerciseMax::because(self::REASON, fn () => $max->update([
                'tm_kg' => StrengthMath::trainingMax((float) $max->e1rm_kg),
                'e1rm_kg' => $honest ?: $max->e1rm_kg,
            ]));
        });
    }

    public function down(): void
    {
        ExerciseMaxLog::where('reason', self::REASON)->orderByDesc('id')->get()->each(function (ExerciseMaxLog $log) {
            DB::table('exercise_maxes')->where('user_id', $log->user_id)->where('exercise_id', $log->exercise_id)
                ->update(['e1rm_kg' => $log->e1rm_before, 'tm_kg' => $log->tm_before]);
            $log->delete();
        });
    }
};
