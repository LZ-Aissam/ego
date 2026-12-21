<?php

use App\Game\Effort;
use App\Game\LoadPrescriber;
use App\Models\Exercise;
use App\Models\User;
use App\Services\ProgramBuilder;
use App\Services\WorkoutSync;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-26 08:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create();
    $this->bench = Exercise::firstWhere('slug', 'bench-press');
    $this->sync = fn (array $sets) => app(WorkoutSync::class)->sync($this->user, ['client_id' => (string) Str::uuid(),
        'started_at' => now()->toIso8601String(), 'finished_at' => now()->toIso8601String(),
        'sets' => array_map(fn ($s) => ['exercise_id' => $this->bench->id, 'weight_kg' => 60, 'reps' => 3, 'done_at' => now()->toIso8601String(), ...$s], $sets)])['workout'];
});

it('traduit le RIR dans l\'ancien ressenti pour garder l\'historique lisible', function () {
    expect(Effort::fromRir(4))->toBe(Effort::EASY)
        ->and(Effort::fromRir(3))->toBe(Effort::EASY)
        ->and(Effort::fromRir(2))->toBe(Effort::HARD)
        ->and(Effort::fromRir(1))->toBe(Effort::HARD)
        ->and(Effort::fromRir(0))->toBe(Effort::LIMIT)
        ->and(Effort::fromRir(null))->toBeNull();
});

it('enregistre le RIR, le ressenti qui en découle et la qualité de vitesse', function () {
    $workout = ($this->sync)([['rir' => 3], ['rir' => 0], ['speed' => 'slowing'], ['effort' => 'hard']]);
    $sets = $workout->sets()->orderBy('position')->get();

    expect($sets->pluck('rir')->all())->toBe([3, 0, null, null])
        ->and($sets->pluck('effort')->all())->toBe(['easy', 'limit', null, 'hard'])
        ->and($sets->pluck('speed')->all())->toBe([null, null, 'slowing', null]);
});

it('refuse une qualité de vitesse inconnue ou un RIR hors plage', function () {
    $this->actingAs($this->user)->postJson('/workouts/sync', ['client_id' => (string) Str::uuid(), 'started_at' => now()->toIso8601String(), 'finished_at' => now()->toIso8601String(),
        'sets' => [['exercise_id' => $this->bench->id, 'weight_kg' => 60, 'reps' => 3, 'done_at' => now()->toIso8601String(), 'speed' => '1.2 m/s', 'rir' => 12]]])
        ->assertStatus(422)->assertJsonValidationErrors(['sets.0.speed', 'sets.0.rir']);
});

it('échecs répétés sur des séances comparables : −5 %, pas −10 %', function () {
    app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'strength', 'weekdays' => [1, 3, 5], 'equipment' => 'gym']);
    $user = $this->user->fresh();
    $user->workingLoads()->updateOrCreate(['exercise_id' => $this->bench->id], ['target_kg' => 100, 'fail_streak' => 1]);
    $workout = app(WorkoutSync::class)->sync($user, ['client_id' => (string) Str::uuid(), 'started_at' => now()->toIso8601String(), 'finished_at' => now()->toIso8601String(),
        'sets' => [['exercise_id' => $this->bench->id, 'weight_kg' => 100, 'reps' => 1, 'effort' => 'limit', 'done_at' => now()->toIso8601String()]]])['workout'];

    app(LoadPrescriber::class)->progress($user, $workout);

    expect((float) $user->workingLoads()->where('exercise_id', $this->bench->id)->value('target_kg'))->toBe(95.0);
});
