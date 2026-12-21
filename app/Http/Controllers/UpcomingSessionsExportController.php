<?php

namespace App\Http\Controllers;

use App\Game\Cycle;
use App\Game\GameDay;
use App\Game\Intent;
use App\Game\LoadPrescriber;
use App\Game\StrengthAnalysis;
use App\Models\ExerciseNote;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les 7 prochaines séances de la rotation, avec charges, séries, répétitions, consignes et l'état de chaque mouvement :
 * un fichier Markdown sans nom ni e-mail, à donner tel quel à une IA externe pour avis.
 */
class UpcomingSessionsExportController extends Controller
{
    public function __invoke(Request $request, LoadPrescriber $prescriber, StrengthAnalysis $analysis): Response
    {
        $user = $request->user();
        $today = GameDay::today();
        $program = $user->activeProgram()->with('days.exercises.exercise')->first();
        abort_if(! $program, 404);
        $days = $program->days->sortBy('position')->values();
        $week = Cycle::week($user, $today);
        $deloadNow = $week === Cycle::LENGTH;

        $done = $user->quests()->where('type', 'training')->where('status', 'done')->whereIn('program_day_id', $days->pluck('id'))->count();
        $last = $user->quests()->where('type', 'training')->where('status', 'done')->whereIn('program_day_id', $days->pluck('id'))->orderByDesc('date')->first();
        $start = $last ? ($days->search(fn ($d) => $d->id === $last->program_day_id) + 1) % $days->count() : 0;

        $md = ['# EGO · 7 prochaines séances', '',
            'Exporté le '.$today->format('d/m/Y').'. Rotation séquentielle de '.$days->count().' séances (une séance faite = la suivante), haut du corps uniquement.',
            'Cycle 5/3/1 en 4 semaines (une semaine = '.$days->count().' séances faites) : '.($week ? Cycle::label($week) : 'hors cycle').'.',
            'Poids du corps : '.($user->weight_kg ? Format::kg((float) $user->weight_kg) : 'inconnu').'. Au poids du corps, la charge indiquée est le lest ajouté.', '',
            '## Mouvements principaux', '', '| Exercice | 1RM estimé | Training Max | Record réel | État | Dernier lourd |', '|---|---|---|---|---|---|'];
        foreach ($days->flatMap->exercises->whereIn('intent', ['wave', 'top', 'max', 'heavy'])->unique('exercise_id') as $line) {
            $a = $analysis->forExercise($user, $line->exercise, $today);
            $md[] = '| '.$line->exercise->name.' | '.($a['e1rm'] ? Format::kg($a['e1rm']) : '—').' | '.($a['tm'] ? Format::kg($a['tm']) : '—').' | '
                .($a['record'] ?? '—').' | '.$a['label'].' | '.($a['daysSinceHeavy'] === null ? '—' : 'il y a '.$a['daysSinceHeavy'].' j').' |';
        }

        $pains = $user->exerciseNotes()->with('exercise')->whereNotNull('pain_zone')->where('created_at', '>=', now()->subDays(ExerciseNote::PAIN_DAYS))->get();
        $md[] = '';
        $md[] = 'Douleurs signalées (14 j) : '.($pains->isEmpty() ? 'aucune.' : $pains->map(fn ($p) => (ExerciseNote::PAIN_ZONES[$p->pain_zone] ?? $p->pain_zone).($p->pain_level !== null ? ' '.$p->pain_level.'/10' : '').' ('.$p->exercise->name.')')->join(', ').'.');

        foreach (range(0, $days->count() - 1) as $i) {
            $day = $days[($start + $i) % $days->count()];
            $sessionWeek = intdiv($done + $i, $days->count()) % Cycle::LENGTH + 1;
            $deload = $sessionWeek === Cycle::LENGTH;
            $objectives = Cycle::shape($day->exercises->map(fn ($l) => ['line' => $l, 'intent' => $l->intent, 'sets' => $l->sets, 'reps_min' => $l->reps_min, 'reps_max' => $l->reps_max])->all(), $sessionWeek);
            if ($deload) {
                $objectives = Cycle::lighten($objectives);
            }
            $md[] = '';
            $md[] = '## Séance '.($i + 1).' · '.$day->name.' · '.Cycle::label($sessionWeek);
            $md[] = '';
            $md[] = '| Exercice | Type | Séries × répétitions | Charge | Repos | Consigne |';
            $md[] = '|---|---|---|---|---|---|';
            foreach ($objectives as $o) {
                $line = $o['line'];
                $exercise = $line->exercise;
                if ($o['intent'] === 'wave') {
                    $kg = $prescriber->waveLoadForWeek($user, $exercise, $sessionWeek);
                    $load = $kg === null ? '—' : Format::kg($kg).($exercise->is_bodyweight ? ' (lest)' : '');
                } elseif ($deload === $deloadNow) {
                    $kg = $prescriber->prescriptionFor($user, $exercise, $o['intent'], (int) $o['reps_max'], $today);
                    $kg ??= $o['intent'] === null ? $user->workingLoads()->where('exercise_id', $exercise->id)->value('target_kg') : null;
                    $load = $kg === null ? 'au ressenti' : Format::kg((float) $kg).($exercise->is_bodyweight ? ' (lest)' : '');
                } else {
                    $load = $deload ? 'allégée, recalculée en semaine 4' : 'recalculée après la semaine allégée';
                }
                $reps = $o['reps_min'] === $o['reps_max'] ? $o['reps_max'] : $o['reps_min'].'–'.$o['reps_max'];
                $md[] = '| '.$exercise->name.' | '.Intent::badge($o['intent']).' | '.$o['sets'].' × '.$reps.($o['intent'] === 'wave' ? '+' : '').' | '.$load.' | '
                    .($line->rest_seconds ? str_replace('.', ',', (string) round($line->rest_seconds / 60, 1)).' min' : '—').' | '.str_replace('|', '/', Intent::cueFor($o['intent'], $deload) ?? '').' |';
            }
        }
        $md[] = '';
        $md[] = 'Règles du moteur : TM = 90 % du 1RM estimé ; vague à 85/90/95 % du TM (60 % en semaine allégée) ; séries de suite à 93 % de la série de vague ; '
            .'hausse du TM seulement après une vague réussie ; aucune hausse sur un exercice avec une douleur ≥ 3/10 signalée depuis moins de 14 jours ; '
            .'1RM estimé (Epley) seulement sur des séries de 1 à 10 répétitions.';

        return response(implode("\n", $md)."\n", 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ego-prochaines-seances-'.$today->format('Y-m-d').'.md"',
        ]);
    }
}
