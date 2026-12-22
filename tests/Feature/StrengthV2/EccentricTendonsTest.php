<?php

use App\Game\Intent;
use App\Game\LoadPrescriber;
use App\Models\Exercise;
use App\Models\Program;
use App\Models\User;
use App\Services\ProgramBuilder;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;

// Excentriques lents pour les tendons (coude, épaule) : programme V2 d'Aïssam mis à jour sur place, sans série en plus.
beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-13 09:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create(['first_name' => 'Aïssam']);
    $this->slug = fn (string $slug) => Exercise::firstWhere('slug', $slug);
    $this->user->exerciseMaxes()->create(['exercise_id' => ($this->slug)('bench-press')->id, 'e1rm_kg' => 75, 'tm_kg' => 70, 'source' => 'wave', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    $this->program = app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'equipment' => 'gym', 'upper_only' => true, 'sequencing' => 'sequential']);
    $this->travelTo(Carbon::parse('2026-12-22 09:00'));
    (require database_path('migrations/2026_12_21_000300_program_v2_for_aissam.php'))->up();
    $this->migration = require database_path('migrations/2026_12_22_000100_eccentric_tendons_for_aissam.php');
    $this->slugsOf = fn (Program $p, int $position) => $p->fresh()->days()->where('position', $position)->first()->exercises()->orderBy('position')->with('exercise')->get()
        ->map(fn ($l) => $l->exercise->slug.':'.($l->intent ?? '-'))->all();
    $this->sets = fn (Program $p) => (int) $p->fresh()->days()->with('exercises')->get()->flatMap->exercises->sum('sets');
});

it('met le programme V2 déjà en place à jour : excentriques à la place des accessoires, mêmes journées, même volume', function () {
    // Programme V2 tel qu'il est en production avant la livraison.
    $day5 = $this->program->days()->where('position', 5)->first();
    $day5->exercises()->where('intent', 'eccentric')->update(['intent' => null, 'exercise_id' => ($this->slug)('skull-crusher')->id, 'reps_min' => 6, 'reps_max' => 8, 'rest_seconds' => 90]);
    $day6 = $this->program->days()->where('position', 6)->first();
    $day6->exercises()->where('intent', 'eccentric')->update(['intent' => null, 'slot' => 'biceps', 'exercise_id' => ($this->slug)('concentration-curl')->id, 'reps_min' => 8, 'reps_max' => 10, 'rest_seconds' => 60]);
    $dayIds = $this->program->days()->orderBy('position')->pluck('id')->all();
    $sets = ($this->sets)($this->program);

    $this->migration->up();
    $this->migration->up();                                                  // rejouable

    expect(($this->slugsOf)($this->program, 5))->toBe(['overhead-press:heavy', 'overhead-press:speed', 'face-pull:-', 'dips:eccentric'])
        ->and(($this->slugsOf)($this->program, 6))->toContain('chin-up:eccentric')->not->toContain('concentration-curl:-')
        ->and($this->program->fresh()->days()->orderBy('position')->pluck('id')->all())->toBe($dayIds)
        ->and(($this->sets)($this->program))->toBe($sets)
        ->and($this->program->fresh()->params['version'])->toBe(2);
});

it('excentrique : descente lente au poids du corps sans lest, 70 % du 1RM de référence à la barre', function () {
    $prescriber = app(LoadPrescriber::class);

    expect($prescriber->prescriptionFor($this->user->fresh(), ($this->slug)('dips'), 'eccentric', 5))->toBeNull()
        ->and($prescriber->prescriptionFor($this->user->fresh(), ($this->slug)('chin-up'), 'eccentric', 5))->toBeNull()
        ->and($prescriber->prescriptionFor($this->user->fresh(), ($this->slug)('bench-press'), 'eccentric', 5))->toBe(52.5)   // 75 × 0,7
        ->and(Intent::cue('eccentric'))->toContain('4 à 5 secondes')
        ->and(Intent::cueFor('eccentric', true))->toContain('récupération');
});

it('ne touche pas un programme qui n\'est pas en V2', function () {
    $other = User::factory()->withMorphology()->create(['first_name' => 'Karim']);
    $program = app(ProgramBuilder::class)->build($other, ['level' => 'beginner', 'goal' => 'strength', 'weekdays' => [1, 3, 5], 'equipment' => 'gym']);
    $before = ($this->sets)($program);

    $this->migration->up();

    expect(($this->sets)($program))->toBe($before);
});
