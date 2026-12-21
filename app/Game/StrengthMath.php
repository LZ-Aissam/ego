<?php

namespace App\Game;

/**
 * Calculs de force du moteur, en un seul endroit :
 * - 1RM estimé (Epley), seulement sur une série de 1 à 10 répétitions ;
 * - charge totale au poids du corps (corps + lest − assistance) ;
 * - Training Max.
 */
final class StrengthMath
{
    /** Pas de charge par défaut sur une barre (deux disques de 1,25 kg). */
    public const STEP = 2.5;

    /** 1RM estimé : la charge pour une répétition, Epley de 2 à 10 répétitions, rien au-delà. */
    public static function e1rm(float $load, int $reps): ?float
    {
        if ($reps < 1 || $reps > self::maxReps() || $load <= 0) {
            return null;
        }

        return round($reps === 1 ? $load : $load * (1 + $reps / 30), 1);
    }

    public static function maxReps(): int
    {
        return (int) config('training.max_reps_for_estimate', 10);
    }

    /** Charge réellement déplacée : lest (négatif = assistance) plus le poids du corps aux exercices au poids du corps. */
    public static function totalLoad(float $weightKg, ?float $bodyweightKg): float
    {
        return $weightKg + ($bodyweightKg ?? 0.0);
    }

    /** Lest maximal estimé : 1RM total moins le poids du corps. */
    public static function maxAddedLoad(float $totalE1rm, float $bodyweightKg): float
    {
        return round($totalE1rm - $bodyweightKg, 1);
    }

    /** Lest à mettre pour une charge totale visée, arrondi bas ; négatif = assistance à demander. */
    public static function addedLoadAt(float $totalTarget, float $bodyweightKg, float $step = self::STEP): float
    {
        return floor(($totalTarget - $bodyweightKg) / $step) * $step;
    }

    public static function trainingMax(float $e1rm): float
    {
        return round($e1rm * self::tmRatio(), 1);
    }

    public static function tmRatio(): float
    {
        return (float) config('training.tm_ratio', 0.9);
    }
}
