<?php

use App\Game\Intent;
use App\Game\LoadPrescriber;
use App\Game\QuestScheduler;
use App\Models\Exercise;
use App\Models\Quest;
use App\Models\User;
use App\Services\ProgramBuilder;
use App\Services\WorkoutBootData;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;

// Semaine allégée (4/4, le 16/11 dans ce calendrier) : récupération, jamais de série au maximum.
beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-26 08:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create();
    $this->slug = fn (string $slug) => Exercise::firstWhere('slug', $slug);
    $this->user->exerciseMaxes()->create(['exercise_id' => ($this->slug)('bench-press')->id, 'e1rm_kg' => 100, 'source' => 'calibration', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5], 'equipment' => 'gym', 'upper_only' => true]);
    $this->user = $this->user->fresh();
    $this->prescriber = app(LoadPrescriber::class);
    $this->boot = function (string $date) {
        $this->travelTo(Carbon::parse($date.' 08:00'));
        app(QuestScheduler::class)->sync($this->user->fresh(), now());
        $quest = Quest::whereDate('date', $date)->where('type', 'training')->firstOrFail();

        return app(WorkoutBootData::class)->forQuest($this->user->fresh(), $quest);
    };
});

it('la vague de la semaine allégée n\'affiche ni record à battre ni consigne de maximum', function () {
    $boot = ($this->boot)('2026-11-16');                                           // lundi, semaine 4
    $wave = collect($boot['plan'])->firstWhere('intent', 'wave');

    expect($boot['deload'])->toBeTrue()
        ->and($wave['recordE1rm'])->toBeNull()
        ->and($wave['intentCue'])->toContain('récupération')
        ->and($wave['intentCue'])->not->toContain('maximum de répétitions')
        ->and($wave['repsMax'])->toBe(5);
});

it('hors semaine allégée, la vague garde son record à battre et une répétition en réserve', function () {
    $boot = ($this->boot)('2026-10-26');
    $wave = collect($boot['plan'])->firstWhere('intent', 'wave');

    expect($boot['deload'])->toBeFalse()
        ->and($wave['recordE1rm'])->not->toBeNull()
        ->and(Intent::cue('wave'))->toContain('1 répétition en réserve');
});

it('en semaine allégée, toutes les consignes visent la récupération', function () {
    $boot = ($this->boot)('2026-11-16');

    expect(collect($boot['plan'])->pluck('recordE1rm')->filter()->all())->toBe([])
        ->and(collect($boot['plan'])->whereIn('intent', ['max', 'explosive', 'speed', 'backoff', 'volume'])->pluck('intentCue')->every(fn ($c) => str_contains($c, 'récupération')))->toBeTrue();
});

it('force max en semaine allégée : 80 % de la charge, lest compris au poids du corps', function () {
    $row = ($this->slug)('barbell-row');
    $dips = ($this->slug)('dips');
    $this->user->workingLoads()->updateOrCreate(['exercise_id' => $row->id], ['target_kg' => 80, 'fail_streak' => 0]);
    $this->user->workingLoads()->updateOrCreate(['exercise_id' => $dips->id], ['target_kg' => 5, 'fail_streak' => 0]);
    $on = Carbon::parse('2026-11-16');

    expect($this->prescriber->prescriptionFor($this->user->fresh(), $row, 'max', 5, $on))->toBe(62.5)    // 64 → 62,5
        ->and($this->prescriber->prescriptionFor($this->user->fresh(), $dips, 'max', 5, $on))->toBe(0.0)  // (70 + 5) × 0,8 = 60 < 70
        ->and($this->prescriber->assistanceFor($this->user->fresh(), $dips, 'max', 5, $on))->toBeNull()   // pas d'assistance en récupération
        ->and($this->prescriber->prescriptionFor($this->user->fresh(), $row, 'max', 5, Carbon::parse('2026-11-09')))->toBe(80.0);
});

it('propose une assistance plutôt qu\'un lest négatif aux tractions en vague', function () {
    $pullUp = ($this->slug)('pull-up');
    $this->user->exerciseMaxes()->create(['exercise_id' => $pullUp->id, 'e1rm_kg' => 80, 'source' => 'calibration', 'measured_at' => now()]);
    $on = Carbon::parse('2026-10-26');

    // TM 72 × 0,85 = 61,2 → 60 au total, sous les 70 kg du corps.
    expect($this->prescriber->prescriptionFor($this->user->fresh(), $pullUp, 'wave', 5, $on))->toBe(0.0)
        ->and($this->prescriber->assistanceFor($this->user->fresh(), $pullUp, 'wave', 5, $on))->toBe(10.0);
});

it('jamais d\'assistance en semaine allégée : le poids du corps suffit pour récupérer', function () {
    $pullUp = ($this->slug)('pull-up');
    $this->user->exerciseMaxes()->create(['exercise_id' => $pullUp->id, 'e1rm_kg' => 93.3, 'source' => 'calibration', 'measured_at' => now()]);

    // Vague allégée : 84 × 0,6 = 50,4 au total, bien sous le poids du corps.
    expect($this->prescriber->assistanceFor($this->user->fresh(), $pullUp, 'wave', 5, Carbon::parse('2026-11-16')))->toBeNull()
        ->and($this->prescriber->assistanceFor($this->user->fresh(), $pullUp, 'backoff', 5, Carbon::parse('2026-11-16')))->toBeNull();
});

it('le lourd à 80 % est lui aussi allégé en semaine de récupération', function () {
    $bench = ($this->slug)('bench-press');

    expect($this->prescriber->prescriptionFor($this->user->fresh(), $bench, 'heavy', 3, Carbon::parse('2026-11-09')))->toBe(80.0)   // 100 × 0,8
        ->and($this->prescriber->prescriptionFor($this->user->fresh(), $bench, 'heavy', 3, Carbon::parse('2026-11-16')))->toBe(62.5); // 80 × 0,8 = 64
});
