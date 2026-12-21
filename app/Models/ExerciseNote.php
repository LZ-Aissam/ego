<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExerciseNote extends Model
{
    /** Zones de douleur qu'on peut signaler pendant la séance. */
    public const PAIN_ZONES = ['shoulder' => 'Épaule', 'elbow' => 'Coude', 'wrist' => 'Poignet', 'back' => 'Dos', 'chest' => 'Pec'];

    /** Une douleur reste signalée à la séance suivante pendant ce nombre de jours. */
    public const PAIN_DAYS = 14;

    /** Douleur à partir de laquelle les hausses de charge de l'exercice sont suspendues (sur 10). */
    public const PAIN_BLOCK_LEVEL = 3;

    protected $fillable = ['user_id', 'workout_id', 'exercise_id', 'text', 'pain_zone', 'pain_level'];

    protected function casts(): array
    {
        return ['pain_level' => 'integer'];
    }

    /**
     * Exercices dont une douleur suspend les hausses : signalée ces 14 derniers jours, à 3/10 ou plus
     * (ou sans intensité, l'ancien format). @return list<int>
     */
    public static function blockedExerciseIds(int $userId, \Carbon\CarbonInterface $at): array
    {
        return self::query()->where('user_id', $userId)->whereNotNull('pain_zone')
            ->where('created_at', '>=', \Illuminate\Support\Carbon::parse($at)->subDays(self::PAIN_DAYS))
            ->where(fn ($q) => $q->whereNull('pain_level')->orWhere('pain_level', '>=', self::PAIN_BLOCK_LEVEL))
            ->distinct()->pluck('exercise_id')->map(fn ($id) => (int) $id)->all();
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
