# Explosif haut du corps Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rééquilibrer le programme 7 jours « Force pure sans jambes » d'Aïssam : explosif en tête des 3 jours lourds, tractions lestées en vague, isolations qui montent, grip lourd.

**Architecture:** Le contenu des séances vient du modèle `database/data/programs/pure-templates.php` (`weeks_upper[7]`) ; une migration applique le nouveau modèle sur place au programme d'Aïssam via `ProgramRefresher::refresh()`. La vague (`LoadPrescriber::waveLoad/waveBase/progressWave`) apprend le poids du corps : base = max total (corps + lest), charge prescrite = lest.

**Tech Stack:** Laravel 11 / PHP 8.3, Pest, Vitest (JS de séance).

**Spec:** `docs/superpowers/specs/2026-12-01-ego-explosif-haut-du-corps-design.md`

## Global Constraints

- Jamais régénérer ni recalibrer le programme d'Aïssam : même programme, mêmes ids de jours, maxis, charges, lest et cycle conservés.
- Ne pas toucher les programmes des autres joueurs (la migration cible `first_name` Aïssam/Aissam, goal `pure`, `upper_only`, 7 jours).
- En production, `/systeme/maj` lance `migrate` PUIS `ExerciseSeeder` : la migration doit créer elle-même le nouvel exercice (lancer `ExerciseSeeder` dans `up()` avant le refresh).
- Base de test : MariaDB WAMP port 3307 (lancer `mysqld.exe` à la main si arrêtée) ; une seule suite à la fois.
- Tout texte visible en français avec accents.

## Review Focus

1. Semaine 1 de la vague aux tractions : le total visé (≈ 71 kg) est sous le poids du corps (70 kg) → lest prescrit 0, jamais négatif, et la série au poids du corps compte quand même comme série de vague.
2. Joueur sans poids renseigné (`weight_kg` null) avec une vague au poids du corps → aucune charge prescrite (null), pas d'erreur.
3. Explosif et vague du même exercice le même jour : interdit par le modèle (J3 = explosif en supination, vague en pronation) — sinon des séries explosives à 0 kg seraient lues comme la série de vague.
4. Séries de tractions explosives du J5 (0 kg) ne doivent pas faire baisser la base de vague des tractions pronation (elles ne sont pas un jour de vague ; `progressWave` ne tourne que si la ligne `wave` existe dans le programme, et filtre les séries ≥ lest — au lest 0 elles seraient retenues) → la progression de vague ne s'applique que si la quête du jour contient l'intention `wave` pour l'exercice.
5. Joueur « haltères » ou « poids du corps » dont le modèle met une vague sur un exercice au poids du corps → comportement inchangé (converti en séries `mass` 5–8, pas de lest).

---

### Task 1: Vague au poids du corps (lest)

**Files:**
- Modify: `app/Game/LoadPrescriber.php` (`waveLoad`, `waveBase`, `cappedE1rm`, `progressWave`, `progress`)
- Test: `tests/Feature/Strength/WeightedWaveTest.php` (nouveau, même mise en place que `WaveTest.php` : cycle semaine 1 le 26/10/2026, utilisateur 70 kg avancé)

**Interfaces:**
- Produces: `prescriptionFor($user, $pullUp, 'wave'|'backoff', 5, $day): ?float` renvoie le lest (≥ 0) pour un exercice `is_bodyweight` ; `exercise_maxes.e1rm_kg` (source `wave`) d'un exercice au poids du corps = max total corps + lest.

- [ ] **Step 1: Écrire les tests rouges**

```php
// max tractions pronation 100 kg (calibration, total), poids 70 kg
it('prescrit le lest de la vague, corps compris', function () {
    // S1 : 100 × 0,9 × 0,85 = 76,5 → total 75 → lest 5 ; suite : 75 × 0,93 (BACKOFF_FACTOR) → lest arrondi bas
    expect(kg('wave', '2026-10-26'))->toBe(5.0)
        ->and(kg('wave', '2026-11-02'))->toBe(10.0)        // 81 → 80 → 10
        ->and(kg('backoff', '2026-10-26'))->toBeGreaterThanOrEqual(0.0);
});
it('ne prescrit jamais un lest négatif', fn () => /* max 80 → S1 61,2 < 70 */ expect(kg('wave','2026-10-26'))->toBe(0.0));
it('sans poids de corps, aucune charge', fn () => /* weight_kg null */ expect(kg('wave','2026-10-26'))->toBeNull());
it('la série de vague lestée fait monter le max total', function () {
    // séance 26/10 : +5 kg × 10 reps → e1RM total (70+5) × (1+10/30) = 100 → base inchangée ; +5 × 12 (plafond 10) idem ;
    // +10 × 8 → 80 × 1,2667 = 101,3 → max stocké 101,3 source wave
});
it('une série de vague ratée à la limite redescend la base de 5 %');
it('des tractions explosives à 0 kg un autre jour ne touchent pas la base de vague');
```

- [ ] **Step 2: Lancer, vérifier l'échec**

Run: `php artisan test tests/Feature/Strength/WeightedWaveTest.php`
Expected: FAIL (lest null : `waveLoad` renvoie null pour `is_bodyweight`).

- [ ] **Step 3: Implémenter**
  - `waveLoad` : pour `is_bodyweight`, total = `base × TRAINING_MAX × WAVE[week][0]` (suite : × `BACKOFF_FACTOR`), lest = `max(0, floor((total − weight_kg) / 2,5) × 2,5)` ; null si `weight_kg` null. Pas de plancher 2,5 au poids du corps.
  - `waveBase` / `cappedE1rm` : séries comptées `(weight_kg + poids du corps)` pour un exercice au poids du corps (ajouter un paramètre `float $bodyweight = 0.0` à `cappedE1rm`).
  - `progressWave` : idem (séries retenues = lest ≥ lest prescrit − 0,001 ; e1RM avec le corps).
  - `progress()` : n'appeler `progressWave` pour un exercice que si `$todayIntents` est null ou contient `wave` pour cet exercice (Review Focus 4).
  - `recordToBeat` reste null au poids du corps (l'UI ne sait pas compter le corps) — hors périmètre.

- [ ] **Step 4: Lancer `WeightedWaveTest`, `WaveTest`, `WeightedBodyweightTest`** → PASS.

- [ ] **Step 5: Commit** `feat: vague aux tractions lestées — le max compte le poids du corps, la charge prescrite est le lest`

---

### Task 2: Nouvelles séances du modèle 7 jours + Marche du fermier

**Files:**
- Modify: `database/data/programs/pure-templates.php` (`w7_bench`, `w7_press`, `w7_back`, `recovery`)
- Modify: `database/data/exercises.php`, `database/data/exercise_guides.php` (nouvel exercice)
- Modify: `app/Services/PowerProgram.php` (`generate` : suite au poids du corps ; `adapt`)
- Test: `tests/Feature/Program/PureSevenDaysTest.php` (mettre à jour les attentes), `tests/Feature/ExerciseSeederTest.php`

**Interfaces:**
- Produces: slug `farmer-walk`, nom `Marche du fermier (secondes)`, muscles `['avant-bras', 'trapèzes']`, équipement `['gym', 'dumbbells']`, `isolation`, slots `['forearms']`, ratio `0.3` (par haltère, comme les autres exercices `dumbbells`).

- [ ] **Step 1: Tests rouges** dans `PureSevenDaysTest` — slugs par jour, dans l'ordre, pour `level advanced, goal pure, upper_only, gym, 7 jours` :
  - J1 `Couché · LOURD` : `clap-push-up` (explosive 4×3, repos 120), `bench-press` wave, `bench-press` backoff, `chin-up` max 5×3, `barbell-curl`, `face-pull`
  - J2 `Militaire · LOURD` : `push-press` (explosive 4×3, repos 150), `overhead-press` wave, `overhead-press` backoff, `dips` max, `overhead-cable-extension`, `lateral-raise`, `wrist-curl`
  - J3 `Dos · LOURD` : `chin-up` explosive 3×3 (repos 120), `pull-up` wave 1×5, `pull-up` backoff 3×5, `barbell-row` max 5×3–5, `incline-dumbbell-curl`, `hammer-curl`, `rear-delt-fly`, `reverse-curl`
  - J7 `Épaules & poignets · RÉCUP` : lignes actuelles + `farmer-walk` (null, 3 séries, 20–30, repos 90) en dernier
  - J4, J5, J6 inchangés.
  - Joueur `dumbbells` : aucune ligne `wave`/`backoff` sur un exercice au poids du corps.
  - `ExerciseSeederTest` : `farmer-walk` existe, `isPerDumbbell()` vrai.
  Vérifier que la limite d'exercices par séance (avancé : 8) ne coupe rien.

- [ ] **Step 2: Lancer** `php artisan test tests/Feature/Program/PureSevenDaysTest.php tests/Feature/ExerciseSeederTest.php` → FAIL.

- [ ] **Step 3: Implémenter**
  - Modèle : lignes ci-dessus (préférés : J1 tirage `['chin-up', 'pull-up', 'inverted-row']`, J3 vague `['pull-up', 'chin-up', 'inverted-row']`, suite `['@same']`).
  - `PowerProgram::generate` : la suite (`backoff`) au poids du corps n'est sautée que si l'équipement n'est pas `gym`.
  - `PowerProgram::adapt` : exercice au poids du corps + équipement ≠ `gym` + intention `wave` → `mass` 5–8 ; `backoff` → `mass` (Review Focus 5).
  - Exercice + guide (étapes : haltères lourds le long du corps, épaules basses, marcher 20 à 30 s ; « répétitions » = secondes ; erreur : épaules qui montent / dos rond).

- [ ] **Step 4: Lancer toute la suite Program + Strength** → PASS (mettre à jour les attentes existantes qui décrivaient l'ancien J1/J2/J3, rien d'autre).

- [ ] **Step 5: Commit** `feat: explosif en tête des jours lourds, tractions pronation en vague, marche du fermier`

---

### Task 3: Isolations débloquées (répétitions proposées)

**Files:**
- Modify: `resources/js/workout/store.js:50-54`
- Test: `resources/js/workout/store.test.js`

Cause : la séance propose les répétitions de la dernière fois (`first?.reps`) ; à 10 sur une plage 10–12, il valide 10 à chaque fois, la double progression (hausse quand toutes les séries atteignent `reps_max`) ne se déclenche jamais.

- [ ] **Step 1: Test rouge** — exercice d'intention `null` ou `mass`, plage 10–12, dernière fois 10 → `draft.reps === 12` ; intention `max` 3–5, dernière fois 8 → 5 (inchangé) ; `wave`/`backoff` inchangés.
- [ ] **Step 2: Lancer** `npx vitest run resources/js/workout/store.test.js` → FAIL.
- [ ] **Step 3:** pour `intent` null ou `mass` avec `target`, `reps: target.repsMax` ; sinon règle actuelle.
- [ ] **Step 4:** Vitest → PASS. `npm run build`.
- [ ] **Step 5: Commit** `fix: isolations — la séance propose le haut de la plage, la charge peut enfin monter`

---

### Task 4: Migration — programme d'Aïssam mis à jour sur place

**Files:**
- Create: `database/migrations/2026_12_01_000100_explosive_upper_for_aissam.php`
- Test: `tests/Feature/Program/ExplosiveUpperUpgradeTest.php` (calqué sur `SevenDaysUpgradeTest.php`)

- [ ] **Step 1: Tests rouges**
  - même programme (même id, mêmes 7 ids de jours), J1/J2/J3/J7 aux nouveaux contenus ;
  - maxis (couché 80, tractions), `calibrated_at`, semaine du cycle et charges de travail existantes (rowing, dips, supination) inchangés ;
  - `farmer-walk` existe après la migration même si `exercises` ne l'avait pas (supprimer la ligne avant d'appeler `up()`) et reçoit une charge de départ ;
  - la quête du jour pas commencée prend le nouveau contenu ;
  - autres joueurs et programme d'Aïssam à 5 jours non touchés.
- [ ] **Step 2: Lancer** → FAIL.
- [ ] **Step 3:** `up()` : `Artisan::call('db:seed', ['--class' => ExerciseSeeder::class, '--force' => true])`, puis pour Aïssam (filtre de `2026_11_14_000100_seven_days_for_aissam.php`, avec `count(weekdays) === 7`) : `app(ProgramRefresher::class)->refresh($program)` puis `app(QuestScheduler::class)->programChanged($user->fresh(), GameDay::today())`. `down()` vide.
- [ ] **Step 4: Lancer** le test, puis **toute la suite PHP** (`php artisan test`) et **Vitest** (`npx vitest run`) → tout PASS.
- [ ] **Step 5: Commit** `feat: migration — programme d'Aïssam rééquilibré sur place (explosif, tractions en vague, grip)`
