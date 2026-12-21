import { describe, expect, it, vi } from 'vitest';
import {
    addExercise, addRest, adjustDraft, allTargetsDone, closeStale, createStore, finishWorkout, goTo, hasSets,
    effortFromRir, effortPending, isResting, rateSpeed, speedPending, logSet, skipExercise, newWorkout, rateLastSet, removeLastSet, restProgress, skipRest, toNumber, toPayload, uuid,
} from './store';

function memoryStorage() {
    const data = new Map();
    return {
        getItem: (k) => (data.has(k) ? data.get(k) : null),
        setItem: (k, v) => data.set(k, String(v)),
        removeItem: (k) => data.delete(k),
    };
}

const bench = { id: 1, name: 'Développé couché', isBodyweight: false };
const pullUp = { id: 2, name: 'Tractions', isBodyweight: true };

describe('uuid', () => {
    it('génère un uuid v4 même sans crypto.randomUUID (http sur IP locale)', () => {
        const real = globalThis.crypto;
        vi.stubGlobal('crypto', { getRandomValues: (a) => real.getRandomValues(a) });
        const id = uuid();
        vi.unstubAllGlobals();
        expect(id).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    });
});

describe('toNumber', () => {
    it('accepte la virgule décimale', () => {
        expect(toNumber('62,5')).toBe(62.5);
        expect(toNumber(60)).toBe(60);
        expect(toNumber('')).toBe(0);
        expect(toNumber('abc')).toBe(0);
    });
});

describe('séance', () => {
    it('pré-remplit avec la dernière fois, sinon la charge suggérée, sinon 0 × 10', () => {
        let s = newWorkout('id-1', '2026-10-01T16:00:00.000Z');
        s = addExercise(s, bench, { lastTime: [{ weightKg: 60, reps: 8 }], suggestedKg: 40, restSeconds: 90 });
        expect(s.exercises[0].draft).toEqual({ weightKg: 60, reps: 8 });

        s = addExercise(s, bench, { lastTime: null, suggestedKg: 40, restSeconds: 90 });
        expect(s.exercises[1].draft).toEqual({ weightKg: 40, reps: 10 });

        s = addExercise(s, pullUp, { restSeconds: 90 });
        expect(s.exercises[2].draft).toEqual({ weightKg: 0, reps: 10 });
        expect(s.currentIndex).toBe(2);
    });

    it('garde l\'objectif de la quête et commence au bas de la plage de répétitions', () => {
        let s = addExercise(newWorkout('id', 't'), bench, { restSeconds: 120, target: { sets: 3, repsMin: 6, repsMax: 10 } });
        expect(s.exercises[0].target).toEqual({ sets: 3, repsMin: 6, repsMax: 10 });
        expect(s.exercises[0].draft.reps).toBe(6);

        s = addExercise(s, bench, { lastTime: [{ weightKg: 60, reps: 8 }], restSeconds: 120, target: { sets: 3, repsMin: 6, repsMax: 10 } });
        expect(s.exercises[1].draft.reps).toBe(8);

        s = addExercise(s, pullUp, { restSeconds: 90 });
        expect(s.exercises[2].target).toBeNull();
    });

    it('double progression : propose une répétition de plus que la dernière fois à la même charge', () => {
        // Élévations latérales 10-12 à 7 kg, 10 la dernière fois : proposer 10 bloquait la hausse de charge pour toujours.
        const raise = { id: 39, name: 'Élévations latérales', isBodyweight: false, intent: null };
        const target = { sets: 3, repsMin: 10, repsMax: 12 };
        let s = addExercise(newWorkout('id', 't'), raise, { lastTime: [{ weightKg: 7, reps: 10 }], prescribedKg: 7, restSeconds: 60, target });
        expect(s.exercises[0].draft).toEqual({ weightKg: 7, reps: 11 });

        s = addExercise(s, raise, { lastTime: [{ weightKg: 7, reps: 12 }], prescribedKg: 7, restSeconds: 60, target });
        expect(s.exercises[1].draft.reps).toBe(12);                                 // jamais au-delà du haut de la plage

        s = addExercise(s, raise, { lastTime: [{ weightKg: 7, reps: 12 }], prescribedKg: 8, restSeconds: 60, target });
        expect(s.exercises[2].draft.reps).toBe(10);                                 // charge montée : on repart du bas

        s = addExercise(s, { ...raise, intent: 'mass' }, { lastTime: [{ weightKg: 7, reps: 10 }], prescribedKg: 7, restSeconds: 60, target });
        expect(s.exercises[3].draft.reps).toBe(11);

        s = addExercise(s, { ...bench, intent: 'max' }, { lastTime: [{ weightKg: 80, reps: 3 }], prescribedKg: 80, restSeconds: 180, target: { sets: 5, repsMin: 3, repsMax: 5 } });
        expect(s.exercises[4].draft.reps).toBe(3);                                  // force max : inchangé
    });

    it('ramène les répétitions de la dernière fois dans la plage visée', () => {
        // Échauffement du calibrage à 8 répétitions : la force max en 2-3 ne doit pas proposer 8.
        let s = addExercise(newWorkout('id', 't'), bench, { lastTime: [{ weightKg: 35, reps: 8 }], restSeconds: 240, target: { sets: 4, repsMin: 2, repsMax: 3 } });
        expect(s.exercises[0].draft.reps).toBe(3);

        s = addExercise(s, bench, { lastTime: [{ weightKg: 60, reps: 5 }], restSeconds: 60, target: { sets: 3, repsMin: 12, repsMax: 15 } });
        expect(s.exercises[1].draft.reps).toBe(12);

        s = addExercise(s, bench, { lastTime: [{ weightKg: 60, reps: 8 }], restSeconds: 90 });
        expect(s.exercises[2].draft.reps).toBe(8);
    });

    it('pré-remplit la charge prescrite avant la dernière fois et la suggestion', () => {
        let s = addExercise(newWorkout('id', 't'), bench, { lastTime: [{ weightKg: 60, reps: 8 }], suggestedKg: 40, prescribedKg: 62.5, restSeconds: 120 });
        expect(s.exercises[0].draft.weightKg).toBe(62.5);
        expect(s.exercises[0].prescribedKg).toBe(62.5);

        s = addExercise(s, bench, { lastTime: [{ weightKg: 60, reps: 8 }], restSeconds: 120 });
        expect(s.exercises[1].draft.weightKg).toBe(60);
        expect(s.exercises[1].prescribedKg).toBeNull();
    });

    it('retient que la charge s\'entend par haltère', () => {
        let s = addExercise(newWorkout('id', 't'), { id: 9, name: 'Curl haltères', isBodyweight: false, perDumbbell: true }, { restSeconds: 90 });
        s = addExercise(s, bench, { restSeconds: 90 });
        expect(s.exercises[0].perDumbbell).toBe(true);
        expect(s.exercises[1].perDumbbell).toBe(false);
    });

    it("garde l'intention et sa consigne pour l'écran de séance", () => {
        const s = addExercise(newWorkout('id', 't'), { ...bench, intent: 'speed', intentBadge: '⚡ VITESSE', intentCue: 'Vite !' }, { restSeconds: 60 });
        expect(s.exercises[0].intent).toBe('speed');
        expect(s.exercises[0].intentBadge).toBe('⚡ VITESSE');
        expect(s.exercises[0].intentCue).toBe('Vite !');
    });

    it('ajuste le brouillon par pas de 2,5 kg et 1 rep sans passer sous les minimums', () => {
        let s = addExercise(newWorkout('id', 't'), bench, { suggestedKg: 2.5, restSeconds: 90 });
        s = adjustDraft(s, 'weightKg', -2.5);
        s = adjustDraft(s, 'weightKg', -2.5);
        expect(s.exercises[0].draft.weightKg).toBe(0);
        s.exercises[0].draft.weightKg = '62,5';
        s = adjustDraft(s, 'weightKg', 2.5);
        expect(s.exercises[0].draft.weightKg).toBe(65);
        s.exercises[0].draft.reps = 1;
        s = adjustDraft(s, 'reps', -1);
        expect(s.exercises[0].draft.reps).toBe(1);
    });

    it('valide une série et démarre le repos', () => {
        let s = addExercise(newWorkout('id', 't'), bench, { lastTime: [{ weightKg: 60, reps: 8 }], restSeconds: 90 });
        s = logSet(s, 1_000_000);
        expect(s.exercises[0].sets).toHaveLength(1);
        expect(s.exercises[0].sets[0]).toMatchObject({ weightKg: 60, reps: 8 });
        expect(s.restEndsAt).toBe(1_000_000 + 90_000);
        s = addRest(s, 30, 1_000_000);
        expect(s.restEndsAt).toBe(1_000_000 + 120_000);
        s = skipRest(s);
        expect(s.restEndsAt).toBeNull();
        s = removeLastSet(s);
        expect(s.exercises[0].sets).toHaveLength(0);
    });

    it('ne fait rien sans exercice courant', () => {
        const s = logSet(newWorkout('id', 't'), 0);
        expect(s.restEndsAt).toBeNull();
        expect(hasSets(s)).toBe(false);
    });

    it('produit le contenu envoyé au serveur en ignorant les exercices sans série', () => {
        let s = newWorkout('abc', '2026-10-01T16:00:00.000Z');
        s = addExercise(s, bench, { lastTime: [{ weightKg: 60, reps: 8 }], restSeconds: 90 });
        s = logSet(s, 0);
        s = addExercise(s, pullUp, { restSeconds: 90 });
        s = goTo(s, 0);
        expect(s.currentIndex).toBe(0);
        const p = toPayload(s, '2026-10-01T17:00:00.000Z');
        expect(p).toMatchObject({ client_id: 'abc', started_at: '2026-10-01T16:00:00.000Z', finished_at: '2026-10-01T17:00:00.000Z' });
        expect(p.sets).toEqual([{ exercise_id: 1, weight_kg: 60, reps: 8, done_at: expect.any(String) }]);
    });
});

describe('stockage', () => {
    it('sauvegarde et reprend une séance active', () => {
        const store = createStore(memoryStorage());
        expect(store.loadActive()).toBeNull();
        const s = addExercise(newWorkout('id', 't'), bench, { restSeconds: 90 });
        store.saveActive(s);
        expect(store.loadActive()).toEqual(s);
        store.clearActive();
        expect(store.loadActive()).toBeNull();
    });

    it('sépare les séances de chaque utilisateur sur un même appareil', () => {
        const storage = memoryStorage();
        const alice = createStore(storage, 1);
        const bob = createStore(storage, 2);
        alice.saveActive(addExercise(newWorkout('a', 't'), bench, { restSeconds: 90 }));
        alice.queuePending({ client_id: 'a' });

        expect(bob.loadActive()).toBeNull();
        expect(bob.pending()).toEqual([]);
        expect(alice.pending()).toHaveLength(1);
    });

    it('ignore un contenu corrompu', () => {
        const storage = memoryStorage();
        storage.setItem('ego.activeWorkout', '{pas du json');
        expect(createStore(storage).loadActive()).toBeNull();
    });

    it('met en file d\'attente sans doublon et efface la séance active à la fin', () => {
        const store = createStore(memoryStorage());
        let s = addExercise(newWorkout('abc', 't'), bench, { lastTime: [{ weightKg: 60, reps: 8 }], restSeconds: 90 });
        s = logSet(s, 0);
        store.saveActive(s);
        finishWorkout(store, s, 'fin');
        finishWorkout(store, s, 'fin');
        expect(store.pending()).toHaveLength(1);
        expect(store.loadActive()).toBeNull();
        store.removePending('abc');
        expect(store.pending()).toEqual([]);
    });
});

describe('séance oubliée', () => {
    const HOUR = 3600 * 1000;
    const started = (store, lastSetAt) => {
        let s = addExercise(newWorkout('vieille', '2026-10-14T21:11:17.000Z'), bench, { restSeconds: 90 });
        s = logSet(s, Date.parse(lastSetAt));
        store.saveActive(s);
        return s;
    };

    it("termine à l'heure de sa dernière série une séance sans nouvelle série depuis plus de 6 h", () => {
        const store = createStore(memoryStorage());
        started(store, '2026-10-14T21:35:43.000Z');

        const payload = closeStale(store, Date.parse('2026-10-19T20:20:00.000Z'));

        expect(payload.finished_at).toBe('2026-10-14T21:35:43.000Z');
        expect(store.loadActive()).toBeNull();
        expect(store.pending()).toHaveLength(1);
    });

    it('garde une séance en cours, même passée minuit', () => {
        const store = createStore(memoryStorage());
        started(store, '2026-10-14T21:58:00.000Z');

        expect(closeStale(store, Date.parse('2026-10-14T22:05:00.000Z') + HOUR)).toBeNull();
        expect(store.loadActive()).not.toBeNull();
    });

    it("oublie sans l'envoyer une vieille séance sans aucune série", () => {
        const store = createStore(memoryStorage());
        store.saveActive(addExercise(newWorkout('vide', '2026-10-14T21:11:17.000Z'), bench, { restSeconds: 90 }));

        expect(closeStale(store, Date.parse('2026-10-19T20:20:00.000Z'))).toBeNull();
        expect(store.loadActive()).toBeNull();
        expect(store.pending()).toEqual([]);
    });
});

describe('restProgress', () => {
    it('donne la fraction de repos restante, bornée entre 0 et 1, même après +30 s', () => {
        let s = addExercise(newWorkout('id', 't'), bench, { restSeconds: 90 });
        expect(restProgress(s, 0)).toBe(0);
        s = logSet(s, 0);
        expect(restProgress(s, 0)).toBe(1);
        expect(restProgress(s, 45_000)).toBe(0.5);
        s = addRest(s, 30, 45_000);
        expect(restProgress(s, 45_000)).toBeCloseTo(75 / 120);
        expect(restProgress(s, 999_999)).toBe(0);
        s = skipRest(s);
        expect(restProgress(s, 0)).toBe(0);
    });
});

describe('enchaînement des séries', () => {
    const quest = () => {
        let s = newWorkout('id', 't');
        s = addExercise(s, bench, { restSeconds: 60, target: { sets: 2, repsMin: 6, repsMax: 10 } });
        s = addExercise(s, pullUp, { restSeconds: 60, target: { sets: 1, repsMin: 5, repsMax: 8 } });
        s = addExercise(s, { id: 3, name: 'Curl', isBodyweight: false }, { restSeconds: 60, target: { sets: 1, repsMin: 10, repsMax: 12 } });
        return goTo(s, 0);
    };

    it("refuse une série pendant le repos, l'accepte après « Passer » ou à la fin du chrono", () => {
        let s = quest();
        s = logSet(s, 0);
        expect(isResting(s, 1000)).toBe(true);
        s = logSet(s, 1000);
        expect(s.exercises[0].sets).toHaveLength(1);

        s = skipRest(s);
        expect(isResting(s, 1000)).toBe(false);
        s = logSet(s, 1000);
        expect(s.exercises[0].sets).toHaveLength(2);

        s = goTo(s, 0);
        s.exercises[0].target.sets = 3;
        s = logSet(s, 61000 + 1000);
        expect(s.exercises[0].sets).toHaveLength(3);
    });

    it("passe à l'exercice suivant après la dernière série prévue", () => {
        let s = quest();
        s = logSet(s, 0);
        expect(s.currentIndex).toBe(0);
        expect(s.justAdvanced).toBe(false);
        s = logSet(skipRest(s), 0);
        expect(s.currentIndex).toBe(1);
        expect(s.justAdvanced).toBe(true);
    });

    it('saute un exercice déjà terminé et revient à un exercice laissé en arrière', () => {
        let s = quest();
        s = goTo(s, 1);
        s = logSet(s, 0);                                   // tractions finies → curl (pas encore fait)
        expect(s.currentIndex).toBe(2);
        s = logSet(skipRest(s), 0);                         // curl fini → retour au développé couché
        expect(s.currentIndex).toBe(0);
    });

    it('reste sur place quand tout est fait et le signale', () => {
        let s = quest();
        for (let i = 0; i < 4; i++) s = logSet(skipRest(s), 0);
        expect(allTargetsDone(s)).toBe(true);
        expect(s.justAdvanced).toBe(false);
        expect(s.currentIndex).toBe(2);
    });

    it("ne change pas d'exercice en séance libre", () => {
        let s = addExercise(newWorkout('id', 't'), bench, { restSeconds: 60 });
        s = addExercise(s, pullUp, { restSeconds: 60 });
        s = goTo(s, 0);
        for (let i = 0; i < 5; i++) s = logSet(skipRest(s), 0);
        expect(s.currentIndex).toBe(0);
        expect(allTargetsDone(s)).toBe(false);
    });
});

describe('ressenti des séries lourdes', () => {
    const heavyBench = { ...bench, intent: 'top' };
    const t0 = Date.parse('2026-10-13T16:00:00.000Z');

    it('demande le ressenti après une série record ou force max, pas après une série de masse', () => {
        let s = addExercise(newWorkout('id', 't'), heavyBench, { restSeconds: 300, target: { sets: 1, repsMin: 1, repsMax: 2 } });
        addExercise(s, { ...pullUp, intent: 'mass' }, { restSeconds: 60, target: { sets: 3, repsMin: 8, repsMax: 12 } });
        goTo(s, 0);
        logSet(s, t0);
        expect(effortPending(s)).toBe(true);
        expect(s.currentIndex).toBe(1);                       // passé à l'exercice suivant : le ressenti vise quand même la série record

        rateLastSet(s, 'easy');
        expect(s.exercises[0].sets[0].effort).toBe('easy');
        expect(effortPending(s)).toBe(false);

        skipRest(s);
        logSet(s, t0 + 400_000);
        expect(effortPending(s)).toBe(false);
    });

    it('envoie le ressenti seulement quand il est donné', () => {
        let s = addExercise(newWorkout('abc', 't'), { ...bench, intent: 'max' }, { restSeconds: 240 });
        logSet(s, t0);
        rateLastSet(s, 'limit');
        skipRest(s);
        logSet(s, t0 + 300_000);
        expect(toPayload(s, 'f').sets.map((x) => x.effort)).toEqual(['limit', undefined]);
    });

    it('annuler la dernière série efface la demande de ressenti', () => {
        let s = addExercise(newWorkout('id', 't'), heavyBench, { restSeconds: 300 });
        logSet(s, t0);
        removeLastSet(s);
        expect(effortPending(s)).toBe(false);
    });
});

describe('passer un exercice', () => {
    const t0 = Date.parse('2026-10-01T16:00:00.000Z');
    const target = { sets: 3, repsMin: 5, repsMax: 5 };

    it('passe l\'exercice courant sans série fantôme et avance au suivant non fait', () => {
        let s = addExercise(newWorkout('id', 't'), bench, { restSeconds: 90, target });
        s = addExercise(s, pullUp, { restSeconds: 90, target });
        goTo(s, 0);

        s = skipExercise(s);

        expect(s.exercises[0].skipped).toBe(true);
        expect(s.exercises[0].sets).toEqual([]);
        expect(s.currentIndex).toBe(1);
    });

    it('compte un exercice passé comme réglé : la séance peut se terminer', () => {
        let s = addExercise(newWorkout('id', 't'), bench, { restSeconds: 90, target });
        s = addExercise(s, pullUp, { restSeconds: 90, target });
        for (let i = 0; i < 3; i++) { logSet(s, t0 + i * 1000); skipRest(s); }      // pullUp (courant) fait 3 séries
        goTo(s, 0);
        s = skipExercise(s);

        expect(allTargetsDone(s)).toBe(true);
    });

    it('met les exercices passés (sans série) dans le champ skipped de l\'envoi', () => {
        let s = addExercise(newWorkout('id', 't'), bench, { restSeconds: 90, target });
        s = addExercise(s, pullUp, { restSeconds: 90, target });
        goTo(s, 0);
        s = skipExercise(s);

        expect(toPayload(s, 'f').skipped).toEqual([bench.id]);
    });

    it('revenir sur un exercice passé le réactive (il n\'est plus ni passé ni dans l\'envoi)', () => {
        let s = addExercise(newWorkout('id', 't'), bench, { restSeconds: 90, target });
        s = addExercise(s, pullUp, { restSeconds: 90, target });
        goTo(s, 0);
        s = skipExercise(s);

        goTo(s, 0);
        expect(s.exercises[0].skipped).toBe(false);
        expect(toPayload(s, 'f').skipped).toEqual([]);
    });

    it('marque « à reprendre » un exercice remonté par le serveur (resume)', () => {
        const s = addExercise(newWorkout('id', 't'), { ...bench, resume: true }, { restSeconds: 90, target });

        expect(s.exercises[0].resume).toBe(true);
    });
});

describe('V2 : RIR et qualité de vitesse', () => {
    const heavy = (intent) => {
        const s = newWorkout('id', new Date(0).toISOString());
        addExercise(s, { id: 1, name: 'Couché', intent }, { restSeconds: 60, prescribedKg: 60, target: { sets: 3, repsMin: 3, repsMax: 3 } });
        logSet(s, 0);
        return s;
    };

    it('le RIR fixe aussi l\'ancien ressenti et part au serveur', () => {
        const s = heavy('heavy');
        expect(effortPending(s)).toBe(true);
        rateLastSet(s, 2);
        expect(s.exercises[0].sets[0]).toMatchObject({ rir: 2, effort: 'hard' });
        expect(toPayload(s, 'f').sets[0]).toMatchObject({ rir: 2, effort: 'hard' });
        expect(effortFromRir(0)).toBe('limit');
        expect(effortFromRir(4)).toBe('easy');
    });

    it('une série explosive demande sa vitesse, pas son RIR', () => {
        const s = heavy('explosive');
        expect(effortPending(s)).toBe(false);
        expect(speedPending(s)).toBe(true);
        rateSpeed(s, 'slowing');
        expect(speedPending(s)).toBe(false);
        expect(toPayload(s, 'f').sets[0].speed).toBe('slowing');
        rateSpeed(s, '1.2 m/s');
        expect(s.exercises[0].sets[0].speed).toBe('slowing');
    });
});
