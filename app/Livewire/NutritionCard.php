<?php

namespace App\Livewire;

use App\Game\GameDay;
use App\Models\NutritionLog;
use Livewire\Component;

/** Nutrition du jour sur l'accueil : protéines vers l'objectif (2 g/kg) et compléments choisis, cochés jour par jour (remis à zéro chaque jour de jeu). */
class NutritionCard extends Component
{
    /** Saisie libre de grammes de protéines. */
    public $grams = '';

    public bool $settings = false;

    public ?int $target = null;

    public function mount(): void
    {
        $this->target = NutritionLog::proteinTarget(auth()->user()->weight_kg);
    }

    public function addProtein(int $grams): void
    {
        if ($grams < 1 || $grams > 200) {
            return;
        }
        $log = $this->today();
        $log->protein_entries = [...($log->protein_entries ?? []), $grams];
        $log->protein_g = min(1000, $log->protein_g + $grams);
        $log->save();
    }

    public function addTyped(): void
    {
        $this->validate(['grams' => ['required', 'integer', 'between:1,200']], ['grams.*' => 'Entre 1 et 200 g.']);
        $this->addProtein((int) $this->grams);
        $this->grams = '';
    }

    public function undoProtein(): void
    {
        $log = $this->today();
        $entries = $log->protein_entries ?? [];
        if ($entries === []) {
            return;
        }
        $log->protein_g = max(0, $log->protein_g - array_pop($entries));
        $log->protein_entries = $entries;
        $log->save();
    }

    public function check(string $key): void
    {
        if (! in_array($key, auth()->user()->supplements ?? [], true)) {
            return;
        }
        $log = $this->today();
        $taken = $log->taken ?? [];
        $log->taken = in_array($key, $taken, true) ? array_values(array_diff($taken, [$key])) : [...$taken, $key];
        $log->save();
    }

    public function toggleTracked(string $key): void
    {
        if (! isset(NutritionLog::SUPPLEMENTS[$key])) {
            return;
        }
        $user = auth()->user();
        $tracked = $user->supplements ?? [];
        $tracked = in_array($key, $tracked, true) ? array_values(array_diff($tracked, [$key])) : [...$tracked, $key];
        $user->forceFill(['supplements' => $tracked === [] ? null : $tracked])->save();
    }

    private function today(): NutritionLog
    {
        return auth()->user()->nutritionLogs()->firstOrNew(['date' => GameDay::today()->toDateString()], ['protein_g' => 0]);
    }

    /** Jours d'affilée avant aujourd'hui avec l'objectif de protéines atteint. */
    private function streak(): int
    {
        if (! $this->target) {
            return 0;
        }
        $days = auth()->user()->nutritionLogs()->where('date', '<', GameDay::today()->toDateString())
            ->where('protein_g', '>=', $this->target)->orderByDesc('date')->pluck('date');
        $streak = 0;
        $expected = GameDay::today()->subDay();
        foreach ($days as $date) {
            if (! $date->isSameDay($expected)) {
                break;
            }
            $streak++;
            $expected = $expected->subDay();
        }

        return $streak;
    }

    public function render()
    {
        $user = auth()->user();
        $log = $user->nutritionLogs()->where('date', GameDay::today()->toDateString())->first();
        $tracked = array_values(array_filter($user->supplements ?? [], fn ($k) => isset(NutritionLog::SUPPLEMENTS[$k])));

        return view('livewire.nutrition-card', [
            'protein' => $log?->protein_g ?? 0,
            'canUndo' => ($log?->protein_entries ?? []) !== [],
            'tracked' => $tracked,
            'taken' => $log?->taken ?? [],
            'streak' => $this->streak(),
        ]);
    }
}
