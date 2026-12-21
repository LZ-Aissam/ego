<?php

use App\Livewire\NutritionCard;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 12:00'));
    $this->user = User::factory()->withMorphology(weightKg: 70.0)->create();
    $this->actingAs($this->user);
});

it('fixe l\'objectif de protéines à 2 g par kilo de poids du corps', function () {
    Livewire::test(NutritionCard::class)->assertSet('target', 140)->assertSeeText('0 / 140 g');
});

it('additionne les protéines de la journée et les garde', function () {
    Livewire::test(NutritionCard::class)->call('addProtein', 30)->call('addProtein', 25)->assertSeeText('55 / 140 g');

    expect($this->user->nutritionLogs()->first())->protein_g->toBe(55)->and($this->user->nutritionLogs()->first()->date->toDateString())->toBe('2026-12-21');
});

it('accepte une saisie libre et refuse le n\'importe quoi', function () {
    Livewire::test(NutritionCard::class)->set('grams', '42')->call('addTyped')->assertSeeText('42 / 140 g')
        ->set('grams', '900')->call('addTyped')->assertHasErrors('grams');
});

it('annule la dernière saisie sans descendre sous zéro', function () {
    Livewire::test(NutritionCard::class)->call('addProtein', 30)->call('undoProtein')->assertSeeText('0 / 140 g')->call('undoProtein')->assertSeeText('0 / 140 g');
});

it('suit seulement les compléments choisis et les coche pour la journée', function () {
    Livewire::test(NutritionCard::class)
        ->assertDontSeeText('Créatine')
        ->call('toggleTracked', 'creatine')->call('toggleTracked', 'collagen')
        ->assertSeeText('Créatine')->assertSeeText('3 à 5 g')
        ->call('check', 'creatine')
        ->assertSeeText('1 / 2');

    expect($this->user->fresh()->supplements)->toBe(['creatine', 'collagen'])
        ->and($this->user->nutritionLogs()->first()->taken)->toBe(['creatine']);
});

it('repart de zéro le lendemain, mais garde la série de jours réussis', function () {
    $card = Livewire::test(NutritionCard::class)->call('addProtein', 140);
    $this->travelTo(Carbon::parse('2026-12-22 12:00'));

    Livewire::test(NutritionCard::class)->assertSeeText('0 / 140 g')->assertSeeText("1 jour d'affilée", false);
});

it('refuse un complément inconnu', function () {
    Livewire::test(NutritionCard::class)->call('toggleTracked', 'steroide');
    expect($this->user->fresh()->supplements)->toBeNull();
});

it('apparaît sur l\'accueil', function () {
    $this->get('/')->assertOk()->assertSeeLivewire(NutritionCard::class);
});

it('résume protéines et compléments de la semaine dans le Bilan', function () {
    $this->user->forceFill(['supplements' => ['creatine']])->save();
    foreach (['2026-12-19' => 120, '2026-12-20' => 150, '2026-12-21' => 0] as $date => $g) {
        $this->user->nutritionLogs()->create(['date' => $date, 'protein_g' => $g, 'taken' => $g ? ['creatine'] : []]);
    }

    $this->get('/bilan')->assertOk()->assertSeeText('Protéines : 135 g en moyenne / objectif 140 g · 2 jour(s) notés sur 7')->assertSeeText('Créatine : 2 / 7 jours');
});
