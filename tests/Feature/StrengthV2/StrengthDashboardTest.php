<?php

use App\Models\Exercise;
use App\Models\User;
use App\Services\ProgramBuilder;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(ExerciseSeeder::class);
    $this->travelTo(Carbon::parse('2026-12-21 09:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0, level: 'advanced')->create();
    $bench = Exercise::firstWhere('slug', 'bench-press');
    $this->user->exerciseMaxes()->create(['exercise_id' => $bench->id, 'e1rm_kg' => 75, 'tm_kg' => 70, 'source' => 'wave', 'measured_at' => now()]);
    $this->user->forceFill(['calibrated_at' => now(), 'power_factor' => 1.0])->save();
    app(ProgramBuilder::class)->build($this->user, ['level' => 'advanced', 'goal' => 'pure', 'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'equipment' => 'gym', 'upper_only' => true, 'sequencing' => 'sequential']);
    $w = $this->user->workouts()->create(['client_id' => (string) Str::uuid(), 'started_at' => '2026-11-23 18:00', 'finished_at' => '2026-11-23 19:00', 'bodyweight_kg' => 70]);
    $w->sets()->create(['exercise_id' => $bench->id, 'position' => 1, 'weight_kg' => 62.5, 'reps' => 6, 'effort' => 'limit', 'done_at' => '2026-11-23 18:30']);
});

it('affiche le bilan par mouvement principal, sans rien inventer', function () {
    $this->actingAs($this->user)->get('/bilan')->assertOk()
        ->assertSeeText('Bilan force')
        ->assertSeeText('DÉVELOPPÉ COUCHÉ (BARRE)')
        ->assertSeeText('Manque de fréquence')                     // dernier lourd il y a 28 jours
        ->assertSeeText('il y a 28 j')
        ->assertSeeText('75 kg')                                   // 1RM estimé
        ->assertSeeText('70 kg')                                   // TM
        ->assertSeeText('Vague tour 1 : 85 % du TM × 5+')
        ->assertSeeText('Prochaine charge · 57,5 kg')
        ->assertSeeText('Aucune pesée')
        ->assertSeeText('Sommeil et chaleur : pas encore suivis');
});

it('est accessible depuis les records', function () {
    $this->actingAs($this->user)->get('/records')->assertOk()->assertSee(route('bilan'));
});

it('exporte les 7 prochaines séances en Markdown pour une IA, sans prénom ni date de naissance', function () {
    $md = $this->actingAs($this->user)->get('/profile/prochaines-seances.md')->assertOk()->getContent();

    expect(substr_count($md, '## Séance '))->toBe(7)
        ->and($md)->toContain('| Développé couché (barre) | 75 kg | 70 kg |')
        ->toContain('57,5 kg')                                    // vague tour 1 : 85 % de 70
        ->and(str_contains($md, $this->user->first_name))->toBeFalse()
        ->and(str_contains($md, $this->user->birth_date->format('Y-m-d')))->toBeFalse();
});
