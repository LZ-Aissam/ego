<?php

use App\Game\LoadPrescriber;
use App\Models\Exercise;
use App\Models\Quest;
use App\Models\User;
use App\Services\ProgramBuilder;
use App\Services\WorkoutSync;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

// Vague aux tractions lestées : le max compte le poids du corps (70 kg), la charge prescrite est le lest.
// Cycle : semaine 1 le 26/10, 2 le 2/11, 3 le 9/11, 4 (allégée) le 16/11.
beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-26 08:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create();
    $this->pullUp = Exercise::firstWhere('slug', 'pull-up');
    $this->user->exerciseMaxes()->create(['exercise_id' => $this->pullUp->id, 'e1rm_kg' => 100, 'source' => 'calibration', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    $program = app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5], 'equipment' => 'gym', 'upper_only' => true]);
    // Une ligne de vague aux tractions pronation, comme le futur jour Dos · LOURD.
    $program->days->sortBy('position')->first()->exercises()->create(['exercise_id' => $this->pullUp->id, 'slot' => 'vertical_pull', 'intent' => 'wave', 'sets' => 1, 'reps_min' => 5, 'reps_max' => 5, 'rest_seconds' => 180, 'position' => 20]);
    $this->user = $this->user->fresh();
    $this->prescriber = app(LoadPrescriber::class);
    $this->kg = fn (string $intent, string $date) => $this->prescriber->prescriptionFor($this->user->fresh(), $this->pullUp, $intent, 5, Carbon::parse($date));
});

/** @param  list<array{0: float, 1: int, 2?: string}>  $sets  [lest, répétitions, ressenti] */
function wavePullUp(User $user, string $date, array $sets): \App\Models\Workout
{
    $at = Carbon::parse($date.' 18:00')->toIso8601String();
    $id = Exercise::firstWhere('slug', 'pull-up')->id;

    return app(WorkoutSync::class)->sync($user, ['client_id' => (string) Str::uuid(), 'started_at' => $at, 'finished_at' => $at,
        'sets' => array_map(fn ($s) => ['exercise_id' => $id, 'weight_kg' => $s[0], 'reps' => $s[1], 'effort' => $s[2] ?? null, 'done_at' => $at], $sets)])['workout'];
}

it('prescrit le lest de la vague, poids du corps compris', function () {
    expect(($this->kg)('wave', '2026-10-26'))->toBe(5.0)          // 100 × 0,9 × 0,85 = 76,5 → 75 total → +5
        ->and(($this->kg)('wave', '2026-11-02'))->toBe(10.0)      // 81 → 80 → +10
        ->and(($this->kg)('wave', '2026-11-09'))->toBe(15.0)      // 85,5 → 85 → +15
        ->and(($this->kg)('backoff', '2026-11-02'))->toBe(2.5);   // 80 × 0,93 = 74,4 → 72,5 → +2,5
});

it('ne prescrit jamais un lest négatif', function () {
    $this->user->exerciseMaxes()->where('exercise_id', $this->pullUp->id)->update(['e1rm_kg' => 80]);
    expect(($this->kg)('wave', '2026-10-26'))->toBe(0.0);          // 80 × 0,9 × 0,85 = 61,2 < 70
});

it('sans poids de corps, ne prescrit rien', function () {
    $this->user->forceFill(['weight_kg' => null])->save();
    expect(($this->kg)('wave', '2026-10-26'))->toBeNull();
});

it('relève le max total quand la série de la vague lestée dépasse l\'objectif', function () {
    $notes = $this->prescriber->progress($this->user, wavePullUp($this->user, '2026-10-26', [[10, 8]]));

    // (70 + 10) × (1 + 8/30) = 101,3
    expect((float) $this->user->exerciseMaxes()->where('exercise_id', $this->pullUp->id)->value('e1rm_kg'))->toBe(101.3)
        ->and(collect($notes)->pluck('title')->all())->toContain('RECORD RELEVÉ');
});

it('redescend le TM de 5 % après une série de vague ratée à la limite (le 1RM estimé reste)', function () {
    $this->prescriber->progress($this->user, wavePullUp($this->user, '2026-10-26', [[5, 3, 'limit']]));

    $max = $this->user->exerciseMaxes()->where('exercise_id', $this->pullUp->id)->first();
    expect($max->e1rm_kg)->toBe(100.0)->and($max->trainingMax())->toBe(85.5);
});

it('ne juge pas la vague sur des tractions explosives faites un autre jour', function () {
    $this->user->exerciseMaxes()->where('exercise_id', $this->pullUp->id)->update(['e1rm_kg' => 80]);  // lest de vague 0
    $this->user->quests()->create(['type' => 'training', 'date' => '2026-10-27', 'status' => 'pending', 'title' => 'Vitesse',
        'objectives' => [['exercise_id' => $this->pullUp->id, 'intent' => 'explosive', 'sets' => 5, 'reps_min' => 3, 'reps_max' => 3]]]);

    $this->prescriber->progress($this->user, wavePullUp($this->user, '2026-10-27', [[0, 3, 'limit'], [0, 3, 'limit']]));

    expect((float) $this->user->exerciseMaxes()->where('exercise_id', $this->pullUp->id)->value('e1rm_kg'))->toBe(80.0);
});

it('ne lit pas une série de suite ratée comme la série de la vague quand les deux sont au même lest', function () {
    $this->user->exerciseMaxes()->where('exercise_id', $this->pullUp->id)->update(['e1rm_kg' => 80]);  // vague et suite à 0 kg
    $this->prescriber->progress($this->user, wavePullUp($this->user, '2026-10-26', [[0, 10], [0, 5], [0, 5], [0, 4, 'limit']]));

    // Série de la vague : 70 × (1 + 10/30) = 93,3 → le max monte, il ne redescend pas de 5 %.
    expect((float) $this->user->exerciseMaxes()->where('exercise_id', $this->pullUp->id)->value('e1rm_kg'))->toBe(93.3);
});
