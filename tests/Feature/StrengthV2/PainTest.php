<?php

use App\Game\LoadPrescriber;
use App\Models\Exercise;
use App\Models\User;
use App\Services\ProgramBuilder;
use App\Services\WorkoutSync;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

// Douleur notée 0 à 10 : à partir de 3/10 dans les 14 derniers jours, plus aucune hausse sur l'exercice concerné.
beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-26 08:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create();
    $this->bench = Exercise::firstWhere('slug', 'bench-press');
    $this->user->exerciseMaxes()->create(['exercise_id' => $this->bench->id, 'e1rm_kg' => 100, 'source' => 'calibration', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5], 'equipment' => 'gym', 'upper_only' => true]);
    $this->user = $this->user->fresh();
    $this->session = fn (array $sets, array $notes = []) => app(WorkoutSync::class)->sync($this->user, ['client_id' => (string) Str::uuid(),
        'started_at' => now()->toIso8601String(), 'finished_at' => now()->toIso8601String(), 'notes' => $notes,
        'sets' => array_map(fn ($s) => ['exercise_id' => $this->bench->id, 'weight_kg' => $s[0], 'reps' => $s[1], 'effort' => $s[2] ?? null, 'done_at' => now()->toIso8601String()], $sets)])['workout'];
});

it('enregistre l\'intensité de la douleur', function () {
    ($this->session)([[75, 5]], [['exercise_id' => $this->bench->id, 'pain_zone' => 'shoulder', 'pain_level' => 6]]);

    expect($this->user->exerciseNotes()->first()->pain_level)->toBe(6);
});

it('douleur à 3/10 ou plus : la série de la vague ne monte ni le 1RM ni le TM', function () {
    $workout = ($this->session)([[80, 8, 'hard']], [['exercise_id' => $this->bench->id, 'pain_zone' => 'shoulder', 'pain_level' => 5]]);
    $notes = app(LoadPrescriber::class)->progress($this->user, $workout);

    expect($this->user->exerciseMaxes()->first()->e1rm_kg)->toBe(100.0)
        ->and(collect($notes)->pluck('title')->all())->toContain('DOULEUR · PAS DE HAUSSE');
});

it('une gêne légère (moins de 3/10) ne bloque rien', function () {
    $workout = ($this->session)([[80, 8, 'hard']], [['exercise_id' => $this->bench->id, 'pain_zone' => 'shoulder', 'pain_level' => 2]]);
    app(LoadPrescriber::class)->progress($this->user, $workout);

    expect($this->user->exerciseMaxes()->first()->e1rm_kg)->toBe(101.3);
});

it('une douleur signalée il y a plus de 14 jours ne bloque plus', function () {
    ($this->session)([[75, 5]], [['exercise_id' => $this->bench->id, 'pain_zone' => 'elbow', 'pain_level' => 7]]);
    $this->travelTo(Carbon::parse('2026-11-23 08:00'));
    $workout = ($this->session)([[80, 8, 'hard']]);
    app(LoadPrescriber::class)->progress($this->user, $workout);

    expect($this->user->exerciseMaxes()->first()->e1rm_kg)->toBe(101.3);
});

it('la séance rappelle la douleur, son intensité et le conseil d\'évaluation', function () {
    ($this->session)([[75, 5]], [['exercise_id' => $this->bench->id, 'pain_zone' => 'wrist', 'pain_level' => 7]]);
    $boot = app(\App\Services\WorkoutBootData::class)->for($this->user->fresh());
    $pain = collect($boot['exercises'])->firstWhere('id', $this->bench->id)['pain'];

    expect($pain['level'])->toBe(7)->and($pain['blocks'])->toBeTrue();
});
