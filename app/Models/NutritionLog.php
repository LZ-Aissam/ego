<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionLog extends Model
{
    /** Objectif de protéines : grammes par kilo de poids du corps. */
    public const PROTEIN_PER_KG = 2.0;

    /** Compléments proposés : nom, repère de dose (celui de l'étiquette prime), moment. Aucun n'est conseillé d'office. */
    public const SUPPLEMENTS = [
        'creatine' => ['Créatine', '3 à 5 g de monohydrate, tous les jours (même au repos), à n\'importe quelle heure'],
        'collagen' => ['Collagène + vitamine C', '10 à 15 g de collagène avec un peu de vitamine C, 30 à 60 min avant la séance'],
        'vitamin_d' => ['Vitamine D', 'dose de l\'étiquette ; utile surtout en hiver'],
        'omega3' => ['Oméga-3', '1 à 2 g d\'EPA + DHA, au repas'],
        'magnesium' => ['Magnésium', 'dose de l\'étiquette, le soir'],
        'multivitamin' => ['Multivitamines', '1 par jour, au repas'],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'protein_g' => 'integer', 'protein_entries' => 'array', 'taken' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function proteinTarget(?float $weightKg): ?int
    {
        return $weightKg ? (int) (round($weightKg * self::PROTEIN_PER_KG / 5) * 5) : null;
    }
}
