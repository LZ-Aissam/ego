<?php

namespace App\Services;

use App\Models\Exercise;
use Illuminate\Support\Collection;

/**
 * Programmes à intentions tirés d'un modèle de séances (Force × Vitesse : power-templates.php,
 * Force pure : pure-templates.php), adaptés au niveau et au matériel.
 */
final class PowerProgram
{
    /** @param  string  $split  objectif et nom du découpage : power, pure */
    public function __construct(private string $split = 'power') {}

    public function generate(array $params, Collection $exercises): array
    {
        $templates = require database_path("data/programs/{$this->split}-templates.php");
        // Comme les autres objectifs avec leur exercice de bras : 6, 7 ou 8 exercices par séance.
        $limit = (ProgramGenerator::SLOTS_BY_LEVEL[$params['level']] ?? 5) + 1;
        $weeks = ($params['upper_only'] ?? false) && isset($templates['weeks_upper']) ? $templates['weeks_upper'] : $templates['weeks'];
        // Version 2 du programme (choisie sur place, la V1 reste en copie) : ses séances quand elle existe pour ce nombre de jours.
        if (($params['version'] ?? 1) >= 2 && ($params['upper_only'] ?? false) && isset($templates['weeks_upper_v2'][$params['days']])) {
            $weeks = $templates['weeks_upper_v2'];
        }
        $days = [];

        foreach ($weeks[$params['days']] as $key) {
            [$name, $lines] = $templates['sessions'][$templates['substitutes'][$params['equipment']][$key] ?? $key];
            $used = [];
            $main = [];
            $core = [];

            $previous = null;

            foreach ($lines as [$slot, $intent, $sets, $min, $max, $rest, $preferred]) {
                // Sans ceinture de lest, force max, série record et vague sur une charge réglable : tirage vertical au lieu des tractions lestées.
                $loadable = ($params['no_belt'] ?? false) && in_array($intent, ['max', 'top', 'wave'], true);
                $pick = $preferred === ['@same'] ? $previous : $this->pick($slot, $intent, $preferred, $params['equipment'], $exercises, $used, $loadable);
                // Ligne sans exercice : la suivante « @same » ne doit pas reprendre celui d'une ligne plus haut.
                $previous = $pick;
                if (! $pick) {
                    continue;
                }
                $used[] = $pick->id;

                // Série record : pas pour un débutant, ni sans charge à mesurer. Ses séries lourdes (@same) restent.
                if ($intent === 'top' && ($params['level'] === 'beginner' || $pick->is_bodyweight)) {
                    continue;
                }
                // Séries de suite : sans lest possible (hors salle), la série de la vague en répétitions suffit.
                if ($intent === 'backoff' && $pick->is_bodyweight && $params['equipment'] !== 'gym') {
                    continue;
                }
                $item = $this->adapt(['exercise_id' => $pick->id, 'slot' => $slot, 'intent' => $intent, 'sets' => $sets, 'reps_min' => $min, 'reps_max' => $max, 'rest_seconds' => $rest], $pick, $params['level'], $params['equipment']);
                $slot === 'core' ? $core[] = $item : $main[] = $item;
            }

            $days[] = ['name' => $name, 'type' => 'custom', 'exercises' => [...array_slice($main, 0, max(0, $limit - count($core))), ...$core]];
        }

        return ['split' => $this->split, 'days' => $days];
    }

    /** Premier slug préféré disponible, sinon le premier exercice de l'emplacement pour ce matériel. */
    private function pick(string $slot, ?string $intent, array $preferred, string $equipment, Collection $exercises, array $used, bool $loadable = false): ?Exercise
    {
        // Une salle complète a tout : barre de traction, barres parallèles et sol pour le poids du corps.
        $owned = $equipment === 'gym' ? ['gym', 'bodyweight'] : [$equipment];
        // Sans matériel, le poids du corps reste la seule charge : l'adaptation en fait des séries en répétitions.
        $loadable = $loadable && $equipment !== 'bodyweight';
        $fits = fn (Exercise $e) => array_intersect($owned, $e->equipment) !== [] && ! in_array($e->id, $used, true) && ! ($loadable && $e->is_bodyweight);

        foreach ($preferred as $slug) {
            $exercise = $exercises->firstWhere('slug', $slug);
            if ($exercise && $fits($exercise)) {
                return $exercise;
            }
        }

        // En repli, lourd, rapide ou explosif seulement sur un poly-articulaire : jamais un pull-over à 87,5 %.
        return $exercises->filter(fn (Exercise $e) => in_array($slot, $e->slots, true) && $fits($e) && (in_array($intent, ['mass', null], true) || $e->kind === 'compound'))
            ->sortBy('id')->first();
    }

    private function adapt(array $item, Exercise $exercise, string $level, string $equipment): array
    {
        // Sans charge, force max et vitesse n'ont pas de sens : séries lourdes en répétitions, ou explosivité.
        if ($equipment === 'bodyweight' && $exercise->is_bodyweight) {
            $item = match ($item['intent']) {
                'max' => [...$item, 'intent' => 'mass', 'reps_min' => 5, 'reps_max' => 8],
                'speed' => [...$item, 'intent' => 'explosive'],
                // Vague, suite et volume se règlent en charge : au poids du corps, des séries en répétitions.
                'wave' => [...$item, 'intent' => 'mass', 'reps_min' => 5, 'reps_max' => 8],
                'backoff', 'volume', 'heavy', 'pause', 'eccentric' => [...$item, 'intent' => 'mass'],
                default => $item,
            };
        }

        // Vague au poids du corps sans ceinture de lest ni salle : séries en répétitions.
        if ($equipment !== 'gym' && $exercise->is_bodyweight && in_array($item['intent'], ['wave', 'backoff'], true)) {
            $item = [...$item, 'intent' => 'mass', 'reps_min' => 5, 'reps_max' => 8];
        }

        // Un débutant apprend le geste lourd en 4 à 6 répétitions avant de viser 87,5 %.
        if ($level === 'beginner' && $item['intent'] === 'max') {
            $item = [...$item, 'intent' => 'mass', 'reps_min' => 4, 'reps_max' => 6, 'sets' => max(3, $item['sets'] - 1)];
        }

        return $item;
    }
}
