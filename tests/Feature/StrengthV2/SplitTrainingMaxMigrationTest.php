<?php

use App\Game\LoadPrescriber;
use App\Models\Exercise;
use App\Models\ExerciseMaxLog;
use App\Models\User;
use App\Models\Workout;
use App\Services\ProgramBuilder;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

// Données d'Aïssam au 21/12 : couché 77,8 (= 75 + cran de fin de vague), militaire 56,6 (= 53,8 + cran).
beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-12-21 09:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create();
    $this->bench = Exercise::firstWhere('slug', 'bench-press');
    $this->ohp = Exercise::firstWhere('slug', 'overhead-press');
    $this->user->exerciseMaxes()->create(['exercise_id' => $this->bench->id, 'e1rm_kg' => 77.8, 'source' => 'wave', 'measured_at' => now()]);
    $this->user->exerciseMaxes()->create(['exercise_id' => $this->ohp->id, 'e1rm_kg' => 56.6, 'source' => 'wave', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5], 'equipment' => 'gym', 'upper_only' => true]);

    $workout = $this->user->workouts()->create(['client_id' => (string) Str::uuid(), 'started_at' => now(), 'finished_at' => now(), 'bodyweight_kg' => 70]);
    foreach ([[$this->bench, 62.5, 6], [$this->bench, 40, 20], [$this->bench, 55, 11], [$this->ohp, 45, 4], [$this->ohp, 42.5, 8], [$this->ohp, 30, 15]] as $i => [$ex, $kg, $reps]) {
        $workout->sets()->create(['exercise_id' => $ex->id, 'position' => $i, 'weight_kg' => $kg, 'reps' => $reps, 'done_at' => now()]);
    }
    $this->migration = require database_path('migrations/2026_12_21_000200_split_training_max.php');
    $this->max = fn ($ex) => $this->user->exerciseMaxes()->where('exercise_id', $ex->id)->first();
});

it('recalcule le 1RM sur les vraies séries et garde le TM', function () {
    $wave = fn () => app(LoadPrescriber::class)->prescriptionFor($this->user->fresh(), $this->bench, 'wave', 5);
    $before = $wave();

    $this->migration->up();

    expect(($this->max)($this->bench)->e1rm_kg)->toBe(75.0)
        ->and(($this->max)($this->bench)->trainingMax())->toBe(70.0)
        ->and(($this->max)($this->ohp)->e1rm_kg)->toBe(53.8)
        ->and(($this->max)($this->ohp)->trainingMax())->toBe(50.9)
        ->and($wave())->toBe($before)
        ->and(ExerciseMaxLog::where('user_id', $this->user->id)->count())->toBeGreaterThanOrEqual(2);
});

it('se défait sans perte', function () {
    $this->migration->up();
    $this->migration->down();

    expect(($this->max)($this->bench)->e1rm_kg)->toBe(77.8)
        ->and(($this->max)($this->bench)->tm_kg)->toBeNull()
        ->and(($this->max)($this->ohp)->e1rm_kg)->toBe(56.6);
});
