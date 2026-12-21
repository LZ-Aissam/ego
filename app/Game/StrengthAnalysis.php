<?php

namespace App\Game;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSet;
use App\Support\Format;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Analyse d'un exercice sur ses séances lourdes comparables :
 * - séries d'au moins 80 % du 1RM de référence ;
 * - 1 à 10 répétitions ;
 * - hors semaine allégée.
 * Elle en tire un état parmi 8 (progression réelle ou technique, maintien, manque de données ou de fréquence,
 * fatigue, stagnation, régression), son explication et une action. Jamais de chiffre inventé : sans données, elle le dit.
 */
final class StrengthAnalysis
{
    /** Fenêtre d'analyse (jours). */
    public const WINDOW_DAYS = 56;

    /** Part du 1RM de référence à partir de laquelle une série est « lourde » et comparable. */
    public const HEAVY_SHARE = 0.8;

    /** Au-delà, sans séance lourde : manque de fréquence. */
    public const STALE_DAYS = 21;

    public const STATES = [
        'progress' => ['Progression réelle', 'Ton max estimé monte sur des séries comparables.', 'Continue : suis les charges prescrites, garde 1 à 2 répétitions en réserve.'],
        'technical' => ['Progression technique', 'Même charge, mais avec plus de marge (ressenti ou répétitions en réserve) : la force arrive.', 'Garde la charge encore une séance, puis la hausse viendra d\'elle-même.'],
        'maintain' => ['Maintien', 'Tes performances lourdes restent au même niveau sur peu de séances.', 'Rien à changer : laisse le cycle faire son travail.'],
        'no_data' => ['Manque de données', 'Moins de 2 séances lourdes comparables ces 8 dernières semaines.', 'Fais tes séances lourdes et note ton ressenti : l\'analyse a besoin de données.'],
        'low_frequency' => ['Manque de fréquence', 'Aucune séance lourde depuis plus de 3 semaines : impossible de progresser sans exposition.', 'Priorité : la prochaine séance lourde de cet exercice, à ne pas sauter.'],
        'fatigue' => ['Fatigue potentielle', 'Baisse récente avec des séries à la limite : la récupération ne suit pas.', 'Allège une séance (forme « Fatigué ») ou avance la semaine de récupération ; dors et mange à maintien.'],
        'stagnation' => ['Stagnation probable', 'Même niveau sur au moins 4 séances lourdes étalées sur 3 semaines.', 'Change une variable : microcharge (+1 kg), une série de suite en plus à la place d\'un accessoire, ou une variante (pause, tempo).'],
        'regression' => ['Régression probable', 'Les deux dernières séances lourdes sont nettement sous ton niveau d\'avant.', 'Vérifie sommeil, poids et douleurs ; si ça dure, le TM redescendra de 5 % : mieux vaut reconstruire proprement.'],
    ];

    public function __construct(private LoadPrescriber $prescriber) {}

    /** @return array<string, mixed> */
    public function forExercise(User $user, Exercise $exercise, ?CarbonInterface $today = null): array
    {
        $today = Carbon::parse($today ?? GameDay::today())->startOfDay();
        $max = $user->exerciseMaxes()->where('exercise_id', $exercise->id)->first();
        $e1rm = $this->prescriber->bestE1rm($user, $exercise, 5);
        $bodyweight = (float) ($user->weight_kg ?? 0);
        $record = $user->personalRecords()->where('exercise_id', $exercise->id)->first();

        $sessions = $e1rm ? $this->heavySessions($user, $exercise, $e1rm, $today) : collect();
        $last = $sessions->last();
        $daysSince = $last ? (int) Carbon::parse($last['date'])->startOfDay()->diffInDays($today) : null;
        $state = $this->state($sessions, $daysSince);
        [$label, $explanation, $action] = self::STATES[$state];

        return [
            'exercise' => $exercise,
            'state' => $state,
            'label' => $label,
            'explanation' => $explanation,
            'action' => $action,
            'sessions' => $sessions->count(),
            'series' => $sessions->pluck('e1rm')->all(),
            'e1rm' => $e1rm,
            'tm' => $max ? $max->trainingMax() : ($e1rm ? StrengthMath::trainingMax($e1rm) : null),
            'record' => $record ? ($exercise->is_bodyweight ? '+' : '').Format::kg((float) $record->max_weight_kg).' × '.$record->max_weight_reps : null,
            'relative' => $e1rm && $bodyweight > 0 ? round($e1rm / $bodyweight, 2) : null,
            'lastPerformance' => $last ? $last['label'] : null,
            'daysSinceHeavy' => $daysSince,
            'decision' => in_array($state, ['progress', 'technical'], true) ? 'progression' : 'maintien',
        ];
    }

    /**
     * Séances lourdes comparables de la fenêtre, de la plus ancienne à la plus récente, avec leur meilleure série.
     *
     * @return Collection<int, array{date: string, e1rm: float, kg: float, reps: int, margin: int|null, label: string}>
     */
    private function heavySessions(User $user, Exercise $exercise, float $e1rm, CarbonInterface $today): Collection
    {
        $sets = WorkoutSet::query()->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $user->id)->where('workout_sets.exercise_id', $exercise->id)
            ->whereBetween('workouts.finished_at', [$today->copy()->subDays(self::WINDOW_DAYS), $today->copy()->endOfDay()])
            ->orderBy('workouts.finished_at')
            ->get(['workout_sets.weight_kg', 'workout_sets.reps', 'workout_sets.effort', 'workout_sets.rir', 'workouts.id as wid', 'workouts.finished_at', 'workouts.bodyweight_kg']);

        $deloadCache = [];

        $fallbackBw = (float) ($user->weight_kg ?? 0);

        return $sets->groupBy('wid')->map(function (Collection $group) use ($user, $exercise, $e1rm, $fallbackBw, &$deloadCache) {
            $day = GameDay::of(Carbon::parse($group->first()->finished_at))->toDateString();
            $deloadCache[$day] ??= Cycle::isDeload($user, Carbon::parse($day));
            if ($deloadCache[$day]) {
                return null;
            }
            $best = $group->map(function ($s) use ($exercise, $fallbackBw) {
                // Anciennes séances sans pesée : poids du profil.
                $total = StrengthMath::totalLoad((float) $s->weight_kg, $exercise->is_bodyweight ? (float) ($s->bodyweight_kg ?? $fallbackBw) : null);

                return ['total' => $total, 'kg' => (float) $s->weight_kg, 'reps' => (int) $s->reps, 'e1rm' => StrengthMath::e1rm($total, (int) $s->reps), 'margin' => $this->margin($s)];
            })->filter(fn ($s) => $s['e1rm'] !== null && $s['total'] + 0.001 >= $e1rm * self::HEAVY_SHARE)
                ->sortByDesc('e1rm')->first();

            return $best === null ? null : [
                'date' => $day, 'e1rm' => $best['e1rm'], 'kg' => $best['kg'], 'reps' => $best['reps'], 'margin' => $best['margin'],
                'label' => ($exercise->is_bodyweight ? '+' : '').Format::kg($best['kg']).' × '.$best['reps'],
            ];
        })->filter()->values();
    }

    /** Marge d'une série : le RIR, sinon l'ancien ressenti (facile 3, dur 1, limite 0). */
    private function margin(object $set): ?int
    {
        if ($set->rir !== null) {
            return (int) $set->rir;
        }

        return match ($set->effort) {
            Effort::EASY => 3,
            Effort::HARD => 1,
            Effort::LIMIT => 0,
            default => null,
        };
    }

    private function state(Collection $sessions, ?int $daysSince): string
    {
        if ($daysSince !== null && $daysSince > self::STALE_DAYS) {
            return 'low_frequency';
        }
        if ($sessions->count() < 2) {
            return 'no_data';
        }

        $recent = $sessions->slice(-2);
        $previous = $sessions->slice(0, -2);
        if ($previous->isEmpty()) {
            return 'maintain';
        }
        $now = (float) $recent->max('e1rm');
        $before = (float) $previous->max('e1rm');
        $delta = ($now - $before) / $before;

        if ($delta >= 0.02) {
            return 'progress';
        }
        if ($delta <= -0.05) {
            return $recent->contains(fn ($s) => $s['margin'] === 0) ? 'fatigue' : 'regression';
        }
        // Même charge, plus de marge qu'avant : progression technique.
        $easier = $recent->contains(fn ($r) => $r['margin'] !== null && $previous->contains(
            fn ($p) => abs($p['kg'] - $r['kg']) < 0.01 && $p['reps'] <= $r['reps'] && $p['margin'] !== null && $r['margin'] > $p['margin']));
        if ($easier) {
            return 'technical';
        }
        $span = Carbon::parse($sessions->first()['date'])->diffInDays(Carbon::parse($sessions->last()['date']));

        return $sessions->count() >= 4 && $span >= 21 ? 'stagnation' : 'maintain';
    }
}
