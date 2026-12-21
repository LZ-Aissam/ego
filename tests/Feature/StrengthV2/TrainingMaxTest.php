<?php

use App\Game\LoadPrescriber;
use App\Game\StrengthMath;
use App\Models\Exercise;
use App\Models\ExerciseMaxLog;
use App\Models\User;
use App\Services\ProgramBuilder;
use App\Services\WorkoutSync;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

// V2 : le 1RM estimé (performances réelles) et le Training Max (base de la vague) sont séparés.
// Cycle : semaine 1 le 26/10, 2 le 2/11, 3 le 9/11, 4 (allégée) le 16/11.
beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-26 08:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create();
    $this->bench = Exercise::firstWhere('slug', 'bench-press');
    $this->user->exerciseMaxes()->create(['exercise_id' => $this->bench->id, 'e1rm_kg' => 100, 'source' => 'calibration', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5], 'equipment' => 'gym', 'upper_only' => true]);
    $this->user = $this->user->fresh();
    $this->prescriber = app(LoadPrescriber::class);
    $this->max = fn () => $this->user->exerciseMaxes()->where('exercise_id', $this->bench->id)->first();
});

function v2Bench(User $user, string $date, array $sets, ?float $bodyweight = null): \App\Models\Workout
{
    $at = Carbon::parse($date.' 18:00')->toIso8601String();
    $id = Exercise::firstWhere('slug', 'bench-press')->id;

    return app(WorkoutSync::class)->sync($user, ['client_id' => (string) Str::uuid(), 'started_at' => $at, 'finished_at' => $at,
        'sets' => array_map(fn ($s) => ['exercise_id' => $id, 'weight_kg' => $s[0], 'reps' => $s[1], 'effort' => $s[2] ?? null, 'done_at' => $at], $sets)])['workout'];
}

it('Epley : une répétition vaut sa charge, au-delà de 10 répétitions rien n\'est estimé', function () {
    expect(StrengthMath::e1rm(62.5, 6))->toBe(75.0)
        ->and(StrengthMath::e1rm(45, 4))->toBe(51.0)
        ->and(StrengthMath::e1rm(42.5, 8))->toBe(53.8)
        ->and(StrengthMath::e1rm(100, 1))->toBe(100.0)
        ->and(StrengthMath::e1rm(40, 20))->toBeNull()
        ->and(StrengthMath::e1rm(55, 11))->toBeNull();
});

it('poids du corps : charge totale, lest maximal estimé et charge à un pourcentage', function () {
    // 70 kg + 10 kg de lest × 3 = 80 kg × 1,1 = 88 kg ; lest maximal 18 kg.
    expect(StrengthMath::e1rm(StrengthMath::totalLoad(10, 70), 3))->toBe(88.0)
        ->and(StrengthMath::maxAddedLoad(88.0, 70))->toBe(18.0)
        // 85 % de 88 = 74,8 → 72,5 au total (arrondi bas à 2,5) → lest +2,5
        ->and(StrengthMath::addedLoadAt(88.0 * 0.85, 70))->toBe(2.5)
        // 70 % de 88 = 61,6 → 60 au total → 10 kg d'assistance (négatif)
        ->and(StrengthMath::addedLoadAt(88.0 * 0.70, 70))->toBe(-10.0);
});

it('calcule la vague sur le Training Max enregistré', function () {
    ($this->max)()->update(['e1rm_kg' => 75.0, 'tm_kg' => 70.0, 'source' => 'wave']);

    expect($this->prescriber->prescriptionFor($this->user->fresh(), $this->bench, 'wave', 5, Carbon::parse('2026-10-26')))->toBe(57.5); // 70 × 0,85 = 59,5
});

it('sans TM enregistré, le TM vaut 90 % du 1RM (réglable)', function () {
    config(['training.tm_ratio' => 0.85]);

    expect($this->prescriber->prescriptionFor($this->user->fresh(), $this->bench, 'wave', 5, Carbon::parse('2026-10-26')))->toBe(70.0); // TM 85 × 0,85 = 72,25 → 70 (arrondi bas)
});

it('fin de vague réussie sans nouveau 1RM : le cran monte le TM, pas le 1RM', function () {
    $this->travelTo(Carbon::parse('2026-11-09 08:00'));
    // TM 90 → semaine 3 : 85,5 → 85 kg. 85 × 2 = 90,7 < 100 : pas de nouveau 1RM.
    $this->prescriber->progress($this->user, v2Bench($this->user, '2026-11-09', [[85, 2, 'hard']]));

    $max = ($this->max)();
    expect($max->e1rm_kg)->toBe(100.0)
        ->and($max->trainingMax())->toBe(92.5)
        ->and(ExerciseMaxLog::where('exercise_id', $this->bench->id)->latest('id')->value('reason'))->toContain('fin de vague');
});

it('fin de vague avec un nouveau 1RM : pas de double hausse', function () {
    $this->travelTo(Carbon::parse('2026-11-09 08:00'));
    // 85 × 6 = 102 → TM 91,8 ; pas de cran en plus.
    $this->prescriber->progress($this->user, v2Bench($this->user, '2026-11-09', [[85, 6, 'hard']]));

    $max = ($this->max)();
    expect($max->e1rm_kg)->toBe(102.0)
        ->and($max->trainingMax())->toBe(91.8);
});

it('vague ratée à la limite : le TM baisse de 5 %, le 1RM reste', function () {
    $this->prescriber->progress($this->user, v2Bench($this->user, '2026-10-26', [[75, 3, 'limit']]));

    $max = ($this->max)();
    expect($max->e1rm_kg)->toBe(100.0)
        ->and($max->trainingMax())->toBe(85.5);
});

it('une série de plus de 10 répétitions ne relève pas le 1RM', function () {
    // 75 × 14 ferait 110 avec Epley.
    $this->prescriber->progress($this->user, v2Bench($this->user, '2026-10-26', [[75, 14, 'hard']]));

    expect(($this->max)()->e1rm_kg)->toBe(100.0);
});

it('chaque changement de max est journalisé avec avant et après', function () {
    $this->prescriber->progress($this->user, v2Bench($this->user, '2026-10-26', [[80, 8, 'hard']]));

    $log = ExerciseMaxLog::where('exercise_id', $this->bench->id)->latest('id')->first();
    expect($log->e1rm_before)->toBe(100.0)
        ->and($log->e1rm_after)->toBe(101.3)
        ->and($log->reason)->toContain('vague');
});

it('microcharges réglables : le cran de fin de vague suit l\'incrément de l\'exercice', function () {
    config(['training.increments.bench-press' => 1.0]);
    $this->travelTo(Carbon::parse('2026-11-09 08:00'));
    $this->prescriber->progress($this->user, v2Bench($this->user, '2026-11-09', [[85, 2, 'hard']]));

    expect(($this->max)()->trainingMax())->toBe(91.0);
});
