<?php

namespace App\Models;

use App\Services\RecordCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workout extends Model
{
    protected $fillable = ['client_id', 'started_at', 'finished_at', 'bodyweight_kg', 'skipped_exercise_ids', 'readiness'];

    /** Forme du jour annoncée avant la séance. */
    public const READINESS = ['low', 'normal', 'high'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'bodyweight_kg' => 'float',
            'skipped_exercise_ids' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sets(): HasMany
    {
        return $this->hasMany(WorkoutSet::class)->orderBy('position');
    }

    public function durationMinutes(): int
    {
        return (int) round(abs($this->started_at->diffInMinutes($this->finished_at)));
    }

    public function volume(): float
    {
        $calc = app(RecordCalculator::class);

        return round($this->sets->sum(fn (WorkoutSet $set) => $calc->setVolume(
            $set->weight_kg, $set->reps, $set->exercise->is_bodyweight, $this->bodyweight_kg,
        )), 1);
    }

    /**
     * Séances suspectées d'être des doublons : même jour de jeu qu'une autre, avec au moins la moitié de leurs séries
     * identiques (exercice, charge, répétitions). Signalées seulement, jamais supprimées. @return list<int> identifiants
     */
    public static function suspectedDuplicateIds(int $userId): array
    {
        $workouts = self::with('sets')->where('user_id', $userId)->whereNotNull('finished_at')->orderBy('finished_at')->get();
        $key = fn ($s) => $s->exercise_id.'|'.(float) $s->weight_kg.'|'.$s->reps;
        $ids = [];
        foreach ($workouts->groupBy(fn ($w) => \App\Game\GameDay::of($w->finished_at)->toDateString()) as $day) {
            foreach ($day->values() as $i => $a) {
                foreach ($day->values()->slice($i + 1) as $b) {
                    $common = count(array_intersect($a->sets->map($key)->all(), $b->sets->map($key)->all()));
                    if ($common > 0 && $common * 2 >= min($a->sets->count(), $b->sets->count())) {
                        $ids[] = $b->id;
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
