<?php

namespace App\Game;

/** Ressenti d'une série lourde, donné pendant le repos : il règle la hausse de charge. */
final class Effort
{
    public const EASY = 'easy';

    public const HARD = 'hard';

    public const LIMIT = 'limit';

    public const KEYS = [self::EASY, self::HARD, self::LIMIT];

    /** Qualité de vitesse d'une série explosive ou de vitesse, jugée à l'œil (aucune vitesse en m/s sans capteur). */
    public const SPEEDS = ['very_fast', 'fast', 'slowing', 'slow'];

    /** Répétitions en réserve (RIR) → ressenti : 3 et plus facile, 1 à 2 dur, 0 limite. */
    public static function fromRir(?int $rir): ?string
    {
        return match (true) {
            $rir === null => null,
            $rir >= 3 => self::EASY,
            $rir >= 1 => self::HARD,
            default => self::LIMIT,
        };
    }
}
