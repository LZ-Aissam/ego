<?php

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-12-21 09:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0)->create();
    $this->bench = Exercise::firstWhere('slug', 'bench-press');
    $this->workout = function (string $at, array $sets) {
        $w = $this->user->workouts()->create(['client_id' => (string) Str::uuid(), 'started_at' => $at, 'finished_at' => $at, 'bodyweight_kg' => 70]);
        foreach ($sets as $i => [$kg, $reps]) {
            $w->sets()->create(['exercise_id' => $this->bench->id, 'position' => $i + 1, 'weight_kg' => $kg, 'reps' => $reps, 'done_at' => $at]);
        }

        return $w;
    };
});

it('signale une séance reprise le même jour avec les mêmes séries, sans rien supprimer', function () {
    $a = ($this->workout)('2026-10-14 22:52', array_fill(0, 6, [37.5, 8]));
    $b = ($this->workout)('2026-10-14 23:20', [...array_fill(0, 6, [37.5, 8]), [75, 5]]);
    ($this->workout)('2026-10-15 22:00', array_fill(0, 6, [37.5, 8]));     // autre jour : pas un doublon

    expect(Workout::suspectedDuplicateIds($this->user->id))->toBe([$b->id])
        ->and(Workout::count())->toBe(3);
    $this->actingAs($this->user)->get('/history')->assertOk()->assertSeeText('doublon possible');
});

it('deux séances différentes le même jour ne sont pas des doublons', function () {
    ($this->workout)('2026-11-10 21:33', [[0, 25], [0, 25]]);
    ($this->workout)('2026-11-10 22:40', [[40, 5], [35, 5]]);

    expect(Workout::suspectedDuplicateIds($this->user->id))->toBe([]);
});

it('exporte RIR et vitesse dans le CSV', function () {
    $w = ($this->workout)('2026-12-17 21:00', [[60, 3]]);
    $w->sets()->first()->update(['rir' => 2, 'speed' => 'fast']);

    $csv = $this->actingAs($this->user)->get('/profile/series.csv')->streamedContent();
    expect($csv)->toContain('"Répétitions en réserve";Vitesse')->toContain(';2;Rapide');
});
