<?php

/*
 * Règles du moteur de force, réunies ici pour être réglées sans toucher au code.
 */
return [
    // Training Max : part du 1RM de référence sur laquelle se calcule la vague.
    'tm_ratio' => (float) env('TRAINING_TM_RATIO', 0.9),

    // Au-delà de ce nombre de répétitions, une série ne sert pas à estimer un maximum (l'endurance fausse Epley).
    'max_reps_for_estimate' => 10,

    // Séries de suite : part de la charge de la vague.
    'backoff_ratio' => 0.93,

    // Vague ratée à la limite : le TM redescend de 5 % (le 1RM estimé, lui, ne bouge pas).
    'failed_wave_tm_ratio' => 0.95,

    // Deux séances comparables ratées d'affilée : la charge de travail repart à 95 %.
    'repeated_failure_ratio' => 0.95,

    // Microcharges : pas de hausse par exercice (kg) quand la salle a des petits disques, ex. 'overhead-press' => 1.0.
    // Absent : 2,5 kg sur les poly-articulaires du haut, 1 kg sur l'isolation légère ; sans petits disques, la double
    // progression monte d'abord les répétitions avant la charge.
    'increments' => [],

    // Semaine allégée : charges lourdes hors vague (force max, lest compris) à 80 %.
    'deload_heavy_ratio' => 0.8,
];
