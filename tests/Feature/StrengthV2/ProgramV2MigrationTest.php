<?php

use App\Game\Cycle;
use App\Game\LoadPrescriber;
use App\Models\Exercise;
use App\Models\Program;
use App\Models\User;
use App\Services\ProgramBuilder;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;

// Programme V2 d'Aïssam, sur place : V1 copiée, mêmes journées, même tour du cycle, ~30 % de séries en moins.
beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-13 09:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create(['first_name' => 'Aïssam']);
    $this->slug = fn (string $slug) => Exercise::firstWhere('slug', $slug);
    $this->user->exerciseMaxes()->create(['exercise_id' => ($this->slug)('bench-press')->id, 'e1rm_kg' => 75, 'tm_kg' => 70, 'source' => 'wave', 'measured_at' => now()]);
    $this->user->exerciseMaxes()->create(['exercise_id' => ($this->slug)('overhead-press')->id, 'e1rm_kg' => 53.8, 'tm_kg' => 50.9, 'source' => 'wave', 'measured_at' => now()]);
    $this->user->exerciseMaxes()->create(['exercise_id' => ($this->slug)('pull-up')->id, 'e1rm_kg' => 93.3, 'source' => 'calibration', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    $this->program = app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'equipment' => 'gym', 'upper_only' => true, 'sequencing' => 'sequential']);
    $this->dayIds = $this->program->days->sortBy('position')->pluck('id')->all();
    // Les isométriques n'existent pas encore en production.
    Exercise::whereIn('slug', ['dead-hang', 'pull-up-hold'])->delete();

    $this->travelTo(Carbon::parse('2026-12-21 09:00'));
    $this->migration = require database_path('migrations/2026_12_21_000300_program_v2_for_aissam.php');
    $this->sets = fn (Program $p) => $p->fresh()->days()->with('exercises')->get()->flatMap->exercises->sum('sets');
    $this->slugsOf = fn (Program $p, int $position) => $p->fresh()->days()->where('position', $position)->first()->exercises()->orderBy('position')->with('exercise')->get()
        ->map(fn ($l) => $l->exercise->slug.':'.($l->intent ?? '-'))->all();
});

it('passe le même programme en V2, aux mêmes journées, et garde la V1 en copie inactive', function () {
    $v1Sets = ($this->sets)($this->program);
    $weekBefore = Cycle::week($this->user->fresh(), now());

    $this->migration->up();

    $program = $this->program->fresh();
    $copy = Program::where('copied_from_id', $program->id)->first();
    expect($this->user->fresh()->active_program_id)->toBe($program->id)
        ->and($program->params['version'])->toBe(2)
        ->and($program->name)->toEndWith('· V2')
        ->and($program->days->sortBy('position')->pluck('id')->all())->toBe($this->dayIds)
        ->and(Cycle::week($this->user->fresh(), now()))->toBe($weekBefore)
        ->and($copy->name)->toEndWith('· V1')
        ->and(($this->sets)($copy))->toBe($v1Sets)
        ->and(($this->slugsOf)($copy, 2))->toContain('push-press:explosive');
});

it('V2 : 7 séances, mouvements prioritaires deux fois, pas de développé poussé, volume en baisse', function () {
    $v1Sets = ($this->sets)($this->program);
    $this->migration->up();
    $program = $this->program->fresh();

    expect(($this->slugsOf)($program, 1))->toBe(['clap-push-up:explosive', 'bench-press:wave', 'bench-press:backoff', 'chin-up:max', 'barbell-curl:-', 'face-pull:-'])
        ->and(($this->slugsOf)($program, 2))->toBe(['overhead-press:wave', 'overhead-press:backoff', 'dips:max', 'overhead-cable-extension:-', 'lateral-raise:-', 'wrist-curl:-'])
        ->and(($this->slugsOf)($program, 3))->toContain('pull-up:wave')->toContain('barbell-row:max')->toContain('pull-up-hold:-')
        ->and(($this->slugsOf)($program, 4))->toBe(['bench-press:heavy', 'bench-press:pause', 'close-grip-bench-press:-', 'triceps-pushdown:-', 'cable-lateral-raise:-', 'wrist-extension:-'])
        ->and(($this->slugsOf)($program, 5))->toBe(['overhead-press:heavy', 'overhead-press:speed', 'face-pull:-', 'dips:eccentric'])
        ->and(($this->slugsOf)($program, 6))->toContain('bench-press:speed')->toContain('pull-up:explosive')->toContain('chin-up:eccentric')->not->toContain('concentration-curl:-')
        ->and(($this->slugsOf)($program, 7))->toContain('dead-hang:-')
        ->and($program->days()->where('position', 7)->first()->exercises()->sum('sets'))->toEqual(10)
        ->and(collect(range(1, 7))->flatMap(fn ($p) => ($this->slugsOf)($program, $p))->filter(fn ($s) => str_starts_with($s, 'push-press'))->all())->toBe([])
        ->and((int) ($this->sets)($program))->toBe(101)
        ->and((int) $v1Sets)->toBe(146);
});

it('80 % et pause se calculent sur le 1RM estimé de référence', function () {
    $this->migration->up();
    $prescriber = app(LoadPrescriber::class);
    $bench = ($this->slug)('bench-press');
    $press = ($this->slug)('overhead-press');

    expect($prescriber->prescriptionFor($this->user->fresh(), $bench, 'heavy', 3))->toBe(60.0)     // 75 × 0,8
        ->and($prescriber->prescriptionFor($this->user->fresh(), $bench, 'pause', 5))->toBe(52.5)  // 75 × 0,7
        ->and($prescriber->prescriptionFor($this->user->fresh(), $press, 'heavy', 3))->toBe(42.5); // 53,8 × 0,8 = 43
});

it('ne refait rien une seconde fois, et se défait vers la V1', function () {
    $v1 = ($this->slugsOf)($this->program, 2);
    $this->migration->up();
    $this->migration->up();
    expect(Program::where('copied_from_id', $this->program->id)->count())->toBe(1);

    $this->migration->down();

    expect(($this->slugsOf)($this->program, 2))->toBe($v1)
        ->and($this->program->fresh()->params)->not->toHaveKey('version')
        ->and(Program::where('copied_from_id', $this->program->id)->count())->toBe(0);
});
