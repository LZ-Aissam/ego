const ACTIVE_KEY = 'ego.activeWorkout';
const PENDING_KEY = 'ego.pendingWorkouts';

export function uuid() {
    if (typeof globalThis.crypto?.randomUUID === 'function') {
        return globalThis.crypto.randomUUID();
    }
    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export function toNumber(value) {
    const n = parseFloat(String(value).replace(',', '.'));
    return Number.isFinite(n) ? n : 0;
}

const round2 = (n) => Math.round(n * 100) / 100;

export function newWorkout(clientId, startedAtIso) {
    return { clientId, startedAt: startedAtIso, currentIndex: 0, restEndsAt: null, restTotalMs: null, exercises: [] };
}

const clamp = (n, min, max) => Math.min(max, Math.max(min, n));

export function addExercise(state, exercise, { lastTime = null, suggestedKg = null, prescribedKg = null, restSeconds, target = null }) {
    const first = lastTime?.[0];
    state.exercises.push({
        exerciseId: exercise.id,
        name: exercise.name,
        isBodyweight: exercise.isBodyweight,
        isBarbell: exercise.isBarbell ?? false,
        perDumbbell: exercise.perDumbbell ?? false,
        lastNote: exercise.lastNote ?? null,                                        // note de la dernière fois
        pain: exercise.pain ?? null,                                                // douleur signalée ces 14 derniers jours
        recordE1rm: exercise.recordE1rm ?? null,                                    // maximum estimé à battre (5+, 3+, 1+, record)
        assistKg: exercise.assistKg ?? null,                                        // assistance conseillée (poids du corps)
        alternatives: exercise.alternatives ?? [],
        note: '',
        painZone: null,
        painLevel: null,                                                            // intensité 0 à 10 (facultative)
        intent: exercise.intent ?? null,
        intentBadge: exercise.intentBadge ?? '',
        intentCue: exercise.intentCue ?? null,
        resume: exercise.resume ?? false,                                           // exercice passé la dernière fois, à reprendre
        restSeconds,
        lastTime,
        target,
        prescribedKg,
        // Répétitions de la dernière fois ramenées dans la plage visée : un échauffement à 8 ne fait pas proposer 8 en force max.
        draft: {
            weightKg: prescribedKg ?? first?.weightKg ?? suggestedKg ?? 0,
            reps: target ? clamp(draftReps(exercise, first, prescribedKg, target), target.repsMin, target.repsMax) : first?.reps ?? 10,
        },
        sets: [],
    });
    state.currentIndex = state.exercises.length - 1;
    return state;
}

/**
 * Répétitions proposées. Double progression (exercice du programme sans intention, ou « masse ») : une de plus que
 * la dernière fois à la même charge, pour aller chercher le haut de la plage qui fait monter la charge ; charge montée
 * depuis : on repart du bas. Ailleurs : les répétitions de la dernière fois.
 */
function draftReps(exercise, first, prescribedKg, target) {
    const doubleProgression = 'intent' in exercise && (exercise.intent === null || exercise.intent === 'mass');
    if (!doubleProgression || !first) return first?.reps ?? target.repsMin;
    if (prescribedKg !== null && prescribedKg > toNumber(first.weightKg)) return target.repsMin;
    return first.reps + 1;
}

function current(state) {
    return state.exercises[state.currentIndex] ?? null;
}

export function adjustDraft(state, field, delta) {
    const ex = current(state);
    if (!ex) return state;
    if (field === 'weightKg') {
        ex.draft.weightKg = Math.max(0, round2(toNumber(ex.draft.weightKg) + delta));
    } else {
        ex.draft.reps = Math.max(1, Math.round(toNumber(ex.draft.reps) + delta));
    }
    return state;
}

export function isResting(state, nowMs) {
    return state.restEndsAt !== null && state.restEndsAt !== undefined && nowMs < state.restEndsAt;
}

const targetDone = (ex) => ex.target !== null && ex.target !== undefined && ex.sets.length >= ex.target.sets;

// Prochain exercice de la quête pas encore terminé ni passé : d'abord ceux qui suivent, puis ceux laissés en arrière.
function nextUnfinished(state) {
    const n = state.exercises.length;
    for (let step = 1; step < n; step++) {
        const i = (state.currentIndex + step) % n;
        const ex = state.exercises[i];
        if (ex.target && !targetDone(ex) && !ex.skipped) return i;
    }
    return null;
}

// Un exercice passé (sauté faute de temps) compte comme réglé pour terminer la séance, mais reste « à reprendre ».
export function skipExercise(state) {
    const ex = current(state);
    if (!ex) return state;
    ex.skipped = true;
    const next = nextUnfinished(state);
    if (next !== null) {
        state.currentIndex = next;
        state.justAdvanced = true;
    }
    return state;
}

export function allTargetsDone(state) {
    const planned = state.exercises.filter((ex) => ex.target);
    return planned.length > 0 && planned.every((ex) => targetDone(ex) || ex.skipped);
}

// Séries lourdes dont le ressenti (facile · dur · limite) règle la hausse de charge ; la série de la vague « Limite »
// et ratée fait redescendre son max.
export const RATED_INTENTS = ['wave', 'top', 'max', 'heavy'];

// Séries explosives et de vitesse : on note la qualité de vitesse (à l'œil), jamais une charge à battre.
export const SPEED_INTENTS = ['explosive', 'speed'];
export const SPEEDS = ['very_fast', 'fast', 'slowing', 'slow'];

/** Répétitions en réserve → ancien ressenti (gardé pour l'historique et la progression). */
export function effortFromRir(rir) {
    if (rir === null || rir === undefined) return null;
    return rir >= 3 ? 'easy' : rir >= 1 ? 'hard' : 'limit';
}

export function logSet(state, nowMs) {
    const ex = current(state);
    if (!ex || isResting(state, nowMs)) return state;
    ex.skipped = false;                                                           // une série posée sur un exercice passé le réactive
    state.lastLogged = RATED_INTENTS.includes(ex.intent) ? { exercise: state.currentIndex, set: ex.sets.length } : null;
    state.lastFast = SPEED_INTENTS.includes(ex.intent) ? { exercise: state.currentIndex, set: ex.sets.length } : null;
    ex.sets.push({
        weightKg: Math.max(0, round2(toNumber(ex.draft.weightKg))),
        reps: Math.max(1, Math.round(toNumber(ex.draft.reps))),
        doneAt: new Date(nowMs).toISOString(),
    });
    state.restEndsAt = nowMs + ex.restSeconds * 1000;
    state.restTotalMs = ex.restSeconds * 1000;
    state.justAdvanced = false;
    if (targetDone(ex)) {
        const next = nextUnfinished(state);
        if (next !== null) {
            state.currentIndex = next;
            state.justAdvanced = true;
        }
    }
    return state;
}

export function removeLastSet(state) {
    current(state)?.sets.pop();
    state.lastLogged = null;
    state.lastFast = null;
    return state;
}

function lastLoggedSet(state) {
    const at = state.lastLogged;
    return at ? state.exercises[at.exercise]?.sets[at.set] ?? null : null;
}

export function effortPending(state) {
    const set = lastLoggedSet(state);
    return set !== null && !set.effort;
}

/** Ressenti de la dernière série lourde : un RIR (0 à 4 = « 4 et + ») ou, pour l'ancien format, facile · dur · limite. */
export function rateLastSet(state, effortOrRir) {
    const set = lastLoggedSet(state);
    if (!set) return state;
    if (typeof effortOrRir === 'number') {
        set.rir = effortOrRir;
        set.effort = effortFromRir(effortOrRir);
    } else {
        set.effort = effortOrRir;
    }
    return state;
}

function lastFastSet(state) {
    const at = state.lastFast;
    return at ? state.exercises[at.exercise]?.sets[at.set] ?? null : null;
}

export function speedPending(state) {
    const set = lastFastSet(state);
    return set !== null && !set.speed;
}

export function rateSpeed(state, speed) {
    const set = lastFastSet(state);
    if (set && SPEEDS.includes(speed)) set.speed = speed;
    return state;
}

export function skipRest(state) {
    state.restEndsAt = null;
    state.restTotalMs = null;
    return state;
}

export function addRest(state, seconds, nowMs) {
    state.restEndsAt = Math.max(state.restEndsAt ?? nowMs, nowMs) + seconds * 1000;
    state.restTotalMs = (state.restTotalMs ?? 0) + seconds * 1000;
    return state;
}

export function restProgress(state, nowMs) {
    if (!state.restEndsAt || !state.restTotalMs) return 0;
    return Math.min(1, Math.max(0, (state.restEndsAt - nowMs) / state.restTotalMs));
}

export function goTo(state, index) {
    if (index >= 0 && index < state.exercises.length) {
        state.exercises[index].skipped = false;                                   // ouvrir un exercice passé le réactive
        state.currentIndex = index;
    }
    return state;
}

export function hasSets(state) {
    return state.exercises.some((ex) => ex.sets.length > 0);
}

// Intentions lourdes allégées un jour « fatigué » : la base de la séance, pas les accessoires.
export const HEAVY_INTENTS = ['wave', 'backoff', 'top', 'max', 'volume', 'heavy', 'pause', 'eccentric'];
export const LOW_READINESS_FACTOR = 0.95;

/**
 * Forme du jour annoncée avant la première série. Fatigué : les charges lourdes encore à faire baissent de 5 %
 * (le serveur ne compte pas ce jour comme un échec). Normal ou au top : charges prescrites.
 */
export function setReadiness(state, level) {
    state.readiness = level;
    for (const ex of state.exercises) {
        if (ex.sets.length || !HEAVY_INTENTS.includes(ex.intent) || !ex.prescribedKg) continue;
        const base = ex.prescribedKg;
        ex.draft.weightKg = level === 'low'
            ? Math.max(ex.isBodyweight ? 0 : 2.5, Math.floor((base * LOW_READINESS_FACTOR) / 2.5 + 1e-9) * 2.5)
            : base;
    }
    return state;
}

/**
 * Remplace l'exercice courant (pas encore commencé) par un autre du même emplacement : douleur, machine prise.
 * L'ancien est passé, le remplaçant reprend ses séries visées et se place juste après.
 */
export function replaceExercise(state, exercise, { lastTime = null, suggestedKg = null, prescribedKg = null } = {}) {
    const ex = current(state);
    if (!ex || ex.sets.length) return state;
    const index = state.currentIndex;
    ex.skipped = true;
    ex.replaced = true;
    addExercise(state, { ...exercise, intent: null, intentBadge: '', intentCue: null }, {
        lastTime, suggestedKg, prescribedKg, restSeconds: ex.restSeconds, target: ex.target,
    });
    const added = state.exercises.pop();
    state.exercises.splice(index + 1, 0, added);
    state.currentIndex = index + 1;
    return state;
}

export function setNote(state, text) {
    const ex = current(state);
    if (ex) ex.note = String(text ?? '').slice(0, 280);
    return state;
}

export function setPain(state, zone) {
    const ex = current(state);
    if (!ex) return state;
    ex.painZone = ex.painZone === zone ? null : zone;
    ex.painLevel = ex.painZone ? ex.painLevel ?? 3 : null;
    return state;
}

export function setPainLevel(state, level) {
    const ex = current(state);
    if (ex?.painZone) ex.painLevel = Math.max(0, Math.min(10, Math.round(toNumber(level))));
    return state;
}

export function toPayload(state, finishedAtIso) {
    const notes = state.exercises
        .filter((ex) => (ex.note ?? '').trim() || ex.painZone)
        .map((ex) => ({ exercise_id: ex.exerciseId, text: (ex.note ?? '').trim() || null, pain_zone: ex.painZone ?? null,
            ...(ex.painZone && Number.isInteger(ex.painLevel) ? { pain_level: ex.painLevel } : {}) }));
    return {
        client_id: state.clientId,
        started_at: state.startedAt,
        finished_at: finishedAtIso,
        ...(state.readiness ? { readiness: state.readiness } : {}),
        ...(notes.length ? { notes } : {}),
        // Exercices passés (aucune série) : à reprendre, remontés par le serveur à la prochaine séance.
        // Un exercice remplacé (douleur, machine prise) compte comme passé : la quête n'est pas punie.
        skipped: state.exercises.filter((ex) => ex.skipped && ex.target && ex.sets.length === 0).map((ex) => ex.exerciseId),
        sets: state.exercises.flatMap((ex) => ex.sets.map((set) => ({
            exercise_id: ex.exerciseId,
            weight_kg: set.weightKg,
            reps: set.reps,
            done_at: set.doneAt,
            ...(set.effort ? { effort: set.effort } : {}),
            ...(Number.isInteger(set.rir) ? { rir: set.rir } : {}),
            ...(set.speed ? { speed: set.speed } : {}),
        }))),
    };
}

function readJson(storage, key, fallback) {
    try {
        const raw = storage.getItem(key);
        return raw === null ? fallback : JSON.parse(raw);
    } catch {
        return fallback;
    }
}

// userId : les séances sont rangées par utilisateur, pour qu'un autre compte connecté
// sur le même appareil ne reprenne ni n'envoie la séance de quelqu'un d'autre.
export function createStore(storage, userId = null) {
    const suffix = userId === null ? '' : `.${userId}`;
    const activeKey = ACTIVE_KEY + suffix;
    const pendingKey = PENDING_KEY + suffix;

    return {
        loadActive: () => readJson(storage, activeKey, null),
        saveActive: (state) => storage.setItem(activeKey, JSON.stringify(state)),
        clearActive: () => storage.removeItem(activeKey),
        pending: () => readJson(storage, pendingKey, []),
        queuePending(payload) {
            const list = this.pending().filter((p) => p.client_id !== payload.client_id);
            list.push(payload);
            storage.setItem(pendingKey, JSON.stringify(list));
        },
        removePending(clientId) {
            storage.setItem(pendingKey, JSON.stringify(this.pending().filter((p) => p.client_id !== clientId)));
        },
    };
}

/** Plus de 6 h sans nouvelle série : la séance a été oubliée, pas mise en pause. */
export const STALE_AFTER_MS = 6 * 3600 * 1000;

/**
 * Séance oubliée ouverte : terminée à l'heure de sa dernière série, pour compter le jour où elle a été faite
 * (sans série, elle est simplement oubliée). @return payload mis en file d'attente, ou null
 */
export function closeStale(store, nowMs) {
    const state = store.loadActive();
    if (!state) return null;
    const doneAts = state.exercises.flatMap((ex) => ex.sets.map((set) => Date.parse(set.doneAt)));
    const lastActivity = doneAts.length ? Math.max(...doneAts) : Date.parse(state.startedAt);
    if (!(nowMs - lastActivity > STALE_AFTER_MS)) return null;
    if (!doneAts.length) {
        store.clearActive();
        return null;
    }
    return finishWorkout(store, state, new Date(lastActivity).toISOString());
}

export function finishWorkout(store, state, finishedAtIso) {
    const payload = toPayload(state, finishedAtIso);
    store.queuePending(payload);
    store.clearActive();
    return payload;
}
