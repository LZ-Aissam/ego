<?php

use App\Game\StrengthAnalysis;
use App\Models\Exercise;
use App\Models\User;
use App\Services\ProgramBuilder;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

// Analyse par exercice : seulement des séries comparables (lourdes, 1 à 10 répétitions, hors semaine allégée).
// Programme au calendrier : semaine 4 (allégée) du 16/11, 14/12, 11/01…
beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-26 08:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create();
    $this->row = Exercise::firstWhere('slug', 'barbell-row');
    $this->user->exerciseMaxes()->create(['exercise_id' => $this->row->id, 'e1rm_kg' => 90, 'source' => 'calibration', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5], 'equipment' => 'gym', 'upper_only' => true]);
    $this->user = $this->user->fresh();
    $this->lift = function (string $date, float $kg, int $reps, ?string $effort = 'hard', ?int $rir = null) {
        $w = $this->user->workouts()->create(['client_id' => (string) Str::uuid(), 'started_at' => $date.' 18:00', 'finished_at' => $date.' 19:00', 'bodyweight_kg' => 70]);
        foreach (range(1, 3) as $i) {
            $w->sets()->create(['exercise_id' => $this->row->id, 'position' => $i, 'weight_kg' => $kg, 'reps' => $reps, 'effort' => $effort, 'rir' => $rir, 'done_at' => $date.' 18:30']);
        }
    };
    $this->state = function (string $today) {
        $this->travelTo(Carbon::parse($today.' 12:00'));

        return app(StrengthAnalysis::class)->forExercise($this->user->fresh(), $this->row);
    };
});

it('manque de données avec une seule séance lourde', function () {
    ($this->lift)('2026-10-27', 75, 5);

    expect(($this->state)('2026-10-30')['state'])->toBe('no_data');
});

it('progression réelle quand les meilleures séances récentes dépassent les précédentes', function () {
    ($this->lift)('2026-10-27', 75, 5);
    ($this->lift)('2026-11-03', 75, 5);
    ($this->lift)('2026-11-05', 77.5, 5);
    ($this->lift)('2026-11-10', 80, 5);

    $a = ($this->state)('2026-11-11');
    expect($a['state'])->toBe('progress')
        ->and($a['label'])->toBe('Progression réelle')
        ->and($a['action'])->not->toBe('');
});

it('progression technique : même charge, plus de marge', function () {
    ($this->lift)('2026-10-27', 77.5, 5, 'limit', 0);
    ($this->lift)('2026-10-29', 77.5, 5, 'limit', 0);
    ($this->lift)('2026-11-03', 77.5, 5, 'easy', 3);
    ($this->lift)('2026-11-05', 77.5, 5, 'easy', 3);

    expect(($this->state)('2026-11-06')['state'])->toBe('technical');
});

it('stagnation probable seulement après au moins 4 séances sur 3 semaines', function () {
    ($this->lift)('2026-10-27', 77.5, 5);
    ($this->lift)('2026-11-03', 77.5, 5);
    expect(($this->state)('2026-11-04')['state'])->not->toBe('stagnation');     // deux séances isolées : jamais

    ($this->lift)('2026-11-10', 77.5, 5);
    ($this->lift)('2026-11-24', 77.5, 5);
    $a = ($this->state)('2026-11-25');
    expect($a['state'])->toBe('stagnation')->and($a['explanation'])->not->toBe('');
});

it('ignore la semaine allégée et les séries de plus de 10 répétitions', function () {
    ($this->lift)('2026-10-27', 77.5, 5);
    ($this->lift)('2026-11-03', 77.5, 5);
    ($this->lift)('2026-11-10', 77.5, 5);
    ($this->lift)('2026-11-17', 72.5, 5);                                        // semaine allégée : ne compte pas
    ($this->lift)('2026-11-19', 75, 14);                                          // 14 répétitions : ne compte pas

    expect(($this->state)('2026-11-20')['sessions'])->toBe(3);
});

it('régression probable quand les deux dernières séances baissent nettement, fatigue si elles étaient à la limite', function () {
    ($this->lift)('2026-10-27', 80, 5);
    ($this->lift)('2026-11-03', 80, 5);
    ($this->lift)('2026-11-05', 72.5, 5, 'hard');
    ($this->lift)('2026-11-10', 72.5, 5, 'hard');
    expect(($this->state)('2026-11-11')['state'])->toBe('regression');

    ($this->lift)('2026-11-12', 72.5, 4, 'limit');
    expect(($this->state)('2026-11-13')['state'])->toBe('fatigue');
});

it('manque de fréquence quand le dernier lourd date de plus de 3 semaines', function () {
    ($this->lift)('2026-10-27', 75, 5);
    ($this->lift)('2026-10-29', 77.5, 5);
    ($this->lift)('2026-11-03', 80, 5);

    $a = ($this->state)('2026-11-27');
    expect($a['state'])->toBe('low_frequency')->and($a['daysSinceHeavy'])->toBe(24);
});

it('donne 1RM estimé, record réel, TM et force relative sans rien inventer', function () {
    ($this->lift)('2026-10-27', 80, 5);
    $a = ($this->state)('2026-10-28');

    expect($a['e1rm'])->toBe(90.0)
        ->and($a['tm'])->toBe(81.0)
        ->and($a['relative'])->toBe(1.29)
        ->and($a['lastPerformance'])->toBe('80 kg × 5');
});
