<?php

namespace App\Game;

/** Intention d'un exercice dans un programme : elle fixe la charge, la consigne et la progression. */
final class Intent
{
    public const META = [
        'speed' => ['icon' => '⚡', 'label' => 'VITESSE', 'pct' => 0.575, 'cue' => 'Charge légère : chaque répétition le plus vite possible, arrête la série dès que ça ralentit.'],
        'max' => ['icon' => '🔥', 'label' => 'FORCE MAX', 'pct' => 0.875, 'cue' => 'Lourd : peu de répétitions, toutes parfaites, repos complet.'],
        'explosive' => ['icon' => '💥', 'label' => 'EXPLOSIF', 'pct' => 0.40, 'cue' => 'Explosion maximale, repos complet entre les séries : la qualité avant la fatigue.'],
        'top' => ['icon' => '🏆', 'label' => 'RECORD', 'pct' => 0.925, 'cue' => 'Une seule série très lourde : 1 à 2 répétitions parfaites, puis repos complet avant la suite.'],
        // Vague 5/3/1 : charge fixée par la semaine du cycle (Cycle::WAVE), sur 90 % de la base 1RM.
        'wave' => ['icon' => '🌊', 'label' => 'VAGUE', 'pct' => null, 'cue' => 'Série de la vague : le plus de répétitions propres possible en gardant 1 répétition en réserve, au moins l\'objectif du jour. Propre = descente en 1 à 2 s, barre posée sur la poitrine sans rebond (marque une demi-seconde d\'arrêt), pas d\'élan des jambes au militaire ; arrête quand la barre ralentit franchement et ne compte que les répétitions propres. Plus tu en fais, plus ton max monte. Si elle est Limite, fais une série de moins derrière.'],
        'backoff' => ['icon' => '🔁', 'label' => 'SUITE', 'pct' => null, 'cue' => 'Même mouvement un peu plus léger : répétitions propres et rapides, sans aller à l\'échec.'],
        'volume' => ['icon' => '📦', 'label' => 'VOLUME', 'pct' => 0.70, 'cue' => 'Charge moyenne, toutes les répétitions propres : la base de ta force, sans aller à l\'échec.'],
        // V2 : deuxième exposition lourde sans maximum, et couché avec pause (sur le 1RM estimé de référence).
        'heavy' => ['icon' => '🏋', 'label' => 'LOURD 80 %', 'pct' => 0.80, 'cue' => 'Lourd mais propre : chaque répétition rapide, garde 2 répétitions en réserve. Aucun maximum aujourd\'hui.'],
        'pause' => ['icon' => '⏸', 'label' => 'PAUSE', 'pct' => 0.70, 'cue' => 'Marque 1 seconde d\'arrêt immobile sur la poitrine à chaque répétition, puis pousse le plus vite possible.'],
        // Tendons (coude, épaule) : descente lente, la phase qui les renforce le plus ; au poids du corps, sans lest.
        'eccentric' => ['icon' => '🐢', 'label' => 'EXCENTRIQUE', 'pct' => 0.70, 'cue' => 'Descente lente et contrôlée en 4 à 5 secondes, puis remonte normalement. Garde 2 répétitions en réserve : c\'est la descente qui renforce les tendons du coude et de l\'épaule. Aucune douleur vive, sinon arrête.'],
        'mass' => ['icon' => '🧱', 'label' => 'MASSE', 'pct' => null, 'cue' => 'Contrôle la descente, tension continue.'],
    ];

    public const KEYS = ['speed', 'max', 'explosive', 'top', 'wave', 'backoff', 'volume', 'heavy', 'pause', 'eccentric', 'mass'];

    public const ADVICE = 'Corps sec : vise 1,8 à 2 g de protéines par kg et un léger déficit si tu veux sécher.';

    /** Conseil en tête d'un programme à intentions : la force pure se construit à maintien, pas en déficit. */
    public static function adviceFor(?string $goal): string
    {
        return $goal === 'pure'
            ? 'Force pure : mange à maintien (ni déficit ni surplus), 1,8 à 2 g de protéines par kg, et dors au moins 7 h 30.'
            : self::ADVICE;
    }

    /** Semaine allégée : consignes de récupération (aucune série au maximum, aucun record). */
    public const DELOAD_CUE = 'Semaine de récupération : charge légère, répétitions faciles, garde 3 à 4 répétitions en réserve. Aucun record ni maximum cette semaine.';

    public const DELOAD_CUES = [
        'wave' => 'Semaine de récupération : 5 répétitions faciles, pas une de plus. Garde 3 à 4 répétitions en réserve, aucun record cette semaine.',
        'explosive' => 'Semaine de récupération : quelques répétitions vives et légères, arrête au moindre ralentissement. Rien de fatigant.',
        'speed' => 'Semaine de récupération : répétitions vives et légères, arrête au moindre ralentissement. Rien de fatigant.',
        'eccentric' => 'Semaine de récupération : descente lente sans lest, quelques répétitions faciles, garde 3 à 4 répétitions en réserve.',
    ];

    /** Consigne d'une intention, version récupération en semaine allégée. */
    public static function cueFor(?string $intent, bool $deload): ?string
    {
        if (! $deload || $intent === null) {
            return self::cue($intent);
        }

        return self::DELOAD_CUES[$intent] ?? self::DELOAD_CUE;
    }

    public static function badge(?string $intent): string
    {
        return isset(self::META[$intent]) ? self::META[$intent]['icon'].' '.self::META[$intent]['label'] : '';
    }

    public static function cue(?string $intent): ?string
    {
        return self::META[$intent]['cue'] ?? null;
    }
}
