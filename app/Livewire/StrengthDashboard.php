<?php

namespace App\Livewire;

use App\Game\Cycle;
use App\Game\GameDay;
use App\Game\Intent;
use App\Game\LoadPrescriber;
use App\Game\StrengthAnalysis;
use App\Models\ExerciseNote;
use App\Models\User;
use App\Support\Format;
use App\Support\Sparkline;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Bilan force : pour chaque mouvement principal, état (8 cas), 1RM estimé, record réel, TM, force relative,
 * prochaine charge et sa justification ; puis fréquence réelle, répartition des séries et état physique.
 * Rien n'est inventé : sans données, la page le dit.
 */
#[Title('Bilan force')]
class StrengthDashboard extends Component
{
    /** Intentions qui font d'un exercice un « mouvement principal ». */
    private const MAIN_INTENTS = ['wave', 'top', 'max', 'heavy'];

    public function render(StrengthAnalysis $analysis, LoadPrescriber $prescriber)
    {
        /** @var User $user */
        $user = auth()->user();
        $today = GameDay::today();
        $program = $user->activeProgram()->with('days.exercises.exercise')->first();
        $lines = $program?->days->sortBy('position')->flatMap->exercises ?? collect();
        $week = Cycle::week($user, $today);

        $main = $lines->whereIn('intent', self::MAIN_INTENTS)->groupBy('exercise_id')->map->first()->values();
        $lifts = $main->map(function ($line) use ($analysis, $prescriber, $user, $today, $week) {
            $a = $analysis->forExercise($user, $line->exercise, $today);
            $a['points'] = count($a['series']) > 1 ? Sparkline::points($a['series'], 320, 60) : '';
            $a['next'] = $this->nextLoad($prescriber, $user, $line, $week, $today);
            if ($week === Cycle::LENGTH && in_array($a['state'], ['low_frequency', 'no_data', 'stagnation', 'regression'], true)) {
                $a['action'] = 'Semaine de récupération : reste léger. Ensuite : '.mb_strtolower(mb_substr($a['action'], 0, 1)).mb_substr($a['action'], 1);
            }

            return $a;
        });

        return view('livewire.strength-dashboard', [
            'lifts' => $lifts,
            'cycle' => $week ? Cycle::label($week) : null,
            'sessions' => collect([7, 14, 30])->mapWithKeys(fn ($d) => [$d => $this->sessionsSince($user, $today->copy()->subDays($d - 1))]),
            'rotationDays' => $this->rotationDays($user, $program?->days->count() ?? 7),
            'planned' => $this->plannedByCategory($lines),
            'muscles' => $this->setsByMuscle($user, $today),
            'weights' => $this->weights($user),
            'pains' => $user->exerciseNotes()->with('exercise')->whereNotNull('pain_zone')
                ->where('created_at', '>=', now()->subDays(ExerciseNote::PAIN_DAYS))->latest('id')->get(),
            'nutrition' => $this->nutrition($user, $today),
            'readiness' => $user->workouts()->where('finished_at', '>=', $today->copy()->subDays(29))->whereNotNull('readiness')
                ->pluck('readiness')->countBy()->all(),
        ]);
    }

    /** Prochaine charge de la ligne principale, avec la règle qui la donne. */
    private function nextLoad(LoadPrescriber $prescriber, User $user, $line, ?int $week, Carbon $today): array
    {
        $exercise = $line->exercise;
        $fmt = fn (?float $kg) => $kg === null ? '—' : ($exercise->is_bodyweight ? 'lest +'.Format::kg($kg) : Format::kg($kg));
        if ($line->intent === 'wave') {
            $current = $week ?? 1;
            $next = $current === Cycle::LENGTH ? 1 : $current;
            [$pct, $reps] = Cycle::WAVE[$next];
            $kg = $prescriber->waveLoadForWeek($user, $exercise, $next);
            return ['kg' => $fmt($kg), 'rule' => 'Vague tour '.$next.' : '.round($pct * 100).' % du TM × '.$reps.'+'
                .($current === Cycle::LENGTH ? ' (après la semaine de récupération)' : '')];
        }
        $kg = $prescriber->prescriptionFor($user, $exercise, $line->intent, $line->reps_max, $today);

        $reps = $line->reps_min === $line->reps_max ? $line->reps_max : $line->reps_min.'–'.$line->reps_max;

        return ['kg' => $fmt($kg), 'rule' => Intent::badge($line->intent).' · '.$line->sets.' × '.$reps.($week === Cycle::LENGTH ? ' · charge de la semaine de récupération' : '')];
    }

    private function sessionsSince(User $user, Carbon $from): int
    {
        return $user->workouts()->whereNotNull('finished_at')->where('finished_at', '>=', $from->copy()->startOfDay())->get(['finished_at'])
            ->map(fn ($w) => GameDay::of(Carbon::parse($w->finished_at))->toDateString())->unique()->count();
    }

    /** Durée réelle d'une rotation complète : jours entre la séance faite il y a $perRotation séances et la dernière. */
    private function rotationDays(User $user, int $perRotation): ?int
    {
        $dates = $user->quests()->where('type', 'training')->where('status', 'done')->orderByDesc('date')->limit($perRotation + 1)->pluck('date');
        if ($dates->count() <= $perRotation) {
            return null;
        }

        return (int) Carbon::parse($dates->last())->diffInDays(Carbon::parse($dates->first()));
    }

    /** Séries prévues par rotation, par type de travail. */
    private function plannedByCategory($lines): array
    {
        $category = fn (?string $intent) => match ($intent) {
            'wave', 'backoff', 'top', 'max', 'heavy', 'pause', 'eccentric', 'volume' => 'Force',
            'speed' => 'Vitesse',
            'explosive' => 'Explosivité',
            default => 'Accessoires & récupération',
        };

        return $lines->groupBy(fn ($l) => $category($l->intent))->map->sum('sets')->sortDesc()->all();
    }

    /** Séries réellement faites sur 30 jours, par groupe musculaire principal. */
    private function setsByMuscle(User $user, Carbon $today): array
    {
        return \App\Models\WorkoutSet::query()->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->join('exercises', 'exercises.id', '=', 'workout_sets.exercise_id')
            ->where('workouts.user_id', $user->id)->where('workouts.finished_at', '>=', $today->copy()->subDays(29))
            ->get(['exercises.primary_muscles'])
            ->map(fn ($r) => (json_decode($r->primary_muscles ?? '[]', true) ?: ['autre'])[0])
            ->countBy()->sortDesc()->all();
    }

    /** Protéines et compléments sur les 7 derniers jours (jours non saisis comptés à 0 : rien n'est deviné). */
    private function nutrition(User $user, Carbon $today): array
    {
        $logs = $user->nutritionLogs()->where('date', '>=', $today->copy()->subDays(6)->toDateString())->get();
        $tracked = $user->supplements ?? [];

        return [
            'target' => \App\Models\NutritionLog::proteinTarget($user->weight_kg),
            'logged' => $logs->where('protein_g', '>', 0)->count(),
            'average' => $logs->where('protein_g', '>', 0)->isEmpty() ? null : (int) round($logs->where('protein_g', '>', 0)->avg('protein_g')),
            'supplements' => collect($tracked)->filter(fn ($k) => isset(\App\Models\NutritionLog::SUPPLEMENTS[$k]))
                ->mapWithKeys(fn ($k) => [\App\Models\NutritionLog::SUPPLEMENTS[$k][0] => $logs->filter(fn ($l) => in_array($k, $l->taken ?? [], true))->count()])->all(),
        ];
    }

    /** Pesées : dernière valeur et moyenne glissante sur les 3 dernières (seulement avec 3 pesées ou plus). */
    private function weights(User $user): array
    {
        $all = $user->bodyWeights()->orderBy('date')->get();

        return [
            'count' => $all->count(),
            'last' => $all->last()?->kg,
            'average' => $all->count() >= 3 ? round($all->slice(-3)->avg('kg'), 1) : null,
            'points' => $all->count() > 1 ? Sparkline::points($all->pluck('kg')->map(fn ($k) => (float) $k)->all(), 320, 60) : '',
        ];
    }
}
