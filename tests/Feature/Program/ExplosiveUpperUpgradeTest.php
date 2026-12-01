<?php

use App\Game\Cycle;
use App\Game\QuestScheduler;
use App\Models\Exercise;
use App\Models\Program;
use App\Models\Quest;
use App\Models\User;
use App\Services\ProgramBuilder;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;

// Programme 7 jours d'Aïssam rééquilibré sur place : explosif en tête des jours lourds, tractions en vague, grip lourd.
beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-13 09:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create(['first_name' => 'Aïssam']);
    $this->slug = fn (string $slug) => Exercise::firstWhere('slug', $slug);
    $this->user->exerciseMaxes()->create(['exercise_id' => ($this->slug)('bench-press')->id, 'e1rm_kg' => 77.8, 'source' => 'wave', 'measured_at' => now()]);
    $this->user->exerciseMaxes()->create(['exercise_id' => ($this->slug)('pull-up')->id, 'e1rm_kg' => 93.3, 'source' => 'calibration', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    $this->program = app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'equipment' => 'gym', 'upper_only' => true]);
    $this->dayIds = $this->program->days->sortBy('position')->pluck('id')->all();
    $this->user->workingLoads()->updateOrCreate(['exercise_id' => ($this->slug)('barbell-row')->id], ['target_kg' => 80, 'fail_streak' => 0]);

    // Ancien contenu : jours lourds sans explosif, et la marche du fermier n'existe pas encore en base.
    $this->program->days->sortBy('position')->take(3)->each(fn ($day) => $day->exercises()->where('intent', 'explosive')->delete());
    $walk = Exercise::firstWhere('slug', 'farmer-walk');
    \App\Models\ProgramExercise::where('exercise_id', $walk->id)->delete();
    $this->user->workingLoads()->where('exercise_id', $walk->id)->delete();
    $walk->delete();

    $this->travelTo(Carbon::parse('2026-12-01 09:00'));                         // mardi : jour 2
    $this->upgrade = fn () => (require database_path('migrations/2026_12_01_000100_explosive_upper_for_aissam.php'))->up();
});

it('met à jour le même programme, aux mêmes jours', function () {
    ($this->upgrade)();

    $program = $this->user->fresh()->activeProgram()->with('days.exercises.exercise')->first();
    $days = $program->days->sortBy('position')->values();
    expect($program->id)->toBe($this->program->id)
        ->and(Program::count())->toBe(1)
        ->and($days->pluck('id')->all())->toBe($this->dayIds)
        ->and($days[0]->exercises->sortBy('position')->first()->exercise->slug)->toBe('clap-push-up')
        ->and($days[2]->exercises->firstWhere('intent', 'wave')->exercise->slug)->toBe('pull-up')
        ->and($days[6]->exercises->pluck('exercise.slug')->all())->toContain('farmer-walk');
});

it('crée la marche du fermier et lui donne une charge de départ', function () {
    ($this->upgrade)();

    $walk = Exercise::firstWhere('slug', 'farmer-walk');
    expect($walk)->not->toBeNull()
        ->and($this->user->workingLoads()->where('exercise_id', $walk->id)->value('target_kg'))->not->toBeNull();
});

it('garde maxis, charges, calibrage et semaine du cycle', function () {
    $week = Cycle::week($this->user->fresh(), now());
    ($this->upgrade)();
    $user = $this->user->fresh();

    expect((float) $user->exerciseMaxes()->where('exercise_id', ($this->slug)('bench-press')->id)->value('e1rm_kg'))->toBe(77.8)
        ->and((float) $user->exerciseMaxes()->where('exercise_id', ($this->slug)('pull-up')->id)->value('e1rm_kg'))->toBe(93.3)
        ->and((float) $user->workingLoads()->where('exercise_id', ($this->slug)('barbell-row')->id)->value('target_kg'))->toBe(80.0)
        ->and($user->calibrated_at->toDateString())->toBe('2026-10-13')
        ->and(Cycle::week($user, now()))->toBe($week);
});

it('donne le nouveau contenu à la séance du jour pas encore commencée', function () {
    $this->travelTo(Carbon::parse('2026-10-14 09:00'));                         // mardi : jour 2, lendemain du calibrage
    app(QuestScheduler::class)->sync($this->user->fresh(), now());
    expect(Quest::whereDate('date', '2026-10-14')->where('type', 'training')->exists())->toBeTrue();
    ($this->upgrade)();

    $quest = Quest::whereDate('date', '2026-10-14')->where('type', 'training')->first();
    expect($quest->title)->toContain('LOURD')
        ->and(collect($quest->objectives)->first()['intent'])->toBe('explosive');
});

it('ne touche pas aux autres joueurs', function () {
    $other = User::factory()->withMorphology(level: 'advanced')->create(['first_name' => 'Nitia']);
    $program = app(ProgramBuilder::class)->build($other, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'equipment' => 'gym', 'upper_only' => true]);
    $day1 = $program->days->sortBy('position')->first();
    $day1->exercises()->where('intent', 'explosive')->delete();

    ($this->upgrade)();

    expect($day1->exercises()->where('intent', 'explosive')->exists())->toBeFalse();
});
