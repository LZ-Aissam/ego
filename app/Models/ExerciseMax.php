<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Maximum de référence d'un exercice : le 1RM estimé (e1rm_kg, tiré de séries réellement faites) et le Training Max
 * (tm_kg, la base de la vague ; null = tm_ratio × 1RM). Chaque changement est journalisé dans exercise_max_logs (voir booted()).
 */
class ExerciseMax extends Model
{
    protected $fillable = ['exercise_id', 'e1rm_kg', 'tm_kg', 'best_reps', 'source', 'measured_at'];

    /** Raison écrite dans le journal au prochain enregistrement (voir because()). */
    private static ?string $reason = null;

    protected function casts(): array
    {
        return ['exercise_id' => 'integer', 'e1rm_kg' => 'float', 'tm_kg' => 'float', 'best_reps' => 'integer', 'measured_at' => 'datetime'];
    }

    /** Exécute $write en journalisant ses changements de max avec cette raison. */
    public static function because(string $reason, callable $write): mixed
    {
        $previous = self::$reason;
        self::$reason = $reason;
        try {
            return $write();
        } finally {
            self::$reason = $previous;
        }
    }

    protected static function booted(): void
    {
        static::saved(function (self $max) {
            if (! $max->wasRecentlyCreated && ! $max->wasChanged(['e1rm_kg', 'tm_kg'])) {
                return;
            }
            ExerciseMaxLog::create([
                'user_id' => $max->user_id,
                'exercise_id' => $max->exercise_id,
                'e1rm_before' => $max->wasRecentlyCreated ? null : $max->getOriginal('e1rm_kg'),
                'e1rm_after' => $max->e1rm_kg,
                'tm_before' => $max->wasRecentlyCreated ? null : $max->getOriginal('tm_kg'),
                'tm_after' => $max->tm_kg,
                'source' => $max->source,
                'reason' => self::$reason ?? ($max->source === 'calibration' ? 'calibrage' : 'mise à jour'),
            ]);
        });
    }

    /** Training Max : enregistré, sinon la part tm_ratio du 1RM estimé. */
    public function trainingMax(): float
    {
        return round($this->tm_kg ?? (float) $this->e1rm_kg * (float) config('training.tm_ratio', 0.9), 1);
    }

    /** « 25 répétitions max » au poids du corps, sinon le 1RM estimé. */
    public function label(): string
    {
        return $this->exercise->is_bodyweight && $this->best_reps
            ? $this->best_reps.' répétitions max'
            : \App\Support\Format::kg($this->e1rm_kg);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
