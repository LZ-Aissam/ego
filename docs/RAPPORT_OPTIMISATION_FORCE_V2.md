# Rapport — Moteur de force V2

Date : 21/12/2026. Périmètre : le programme d'Aïssam (force pure, haut du corps, 7 séances en rotation séquentielle).
Les 13 étapes de la mission ont été livrées en 3 mises en ligne : bloc 1 (étapes 1 à 4), bloc 2 (5 à 7), bloc 3 (8 à 13).

## 1. Ce qui était faux dans la V1

| Problème | Effet constaté sur tes données | Correction V2 |
|---|---|---|
| Le « max » de la vague servait à la fois de 1RM affiché et de base de calcul, et prenait +2,5 kg / 0,9 à chaque fin de vague, même sans test réussi | Couché affiché 77,8 kg, militaire 56,6 kg, alors que ta meilleure série réelle donne 75 et 53,8 | 1RM estimé (tes vraies séries) et Training Max (base de calcul) séparés. Le cran de fin de vague s'applique au TM seulement. |
| Epley appliqué à toutes les séries (y compris 15+ répétitions) | Estimations gonflées sur des séries légères | Pas d'estimation au-delà de 10 répétitions ; 1 répétition = la charge |
| La semaine allégée n'allégeait pas vraiment le lourd et proposait de l'assistance aux tractions | Semaine de récupération faussée (et consigne de la vague trop poussée) | Lourd × 0,8, aucune assistance, consignes et bandeau « SEMAINE DE RÉCUPÉRATION » |
| Ressenti en 3 cases (facile / dur / limite) | Peu précis pour décider d'une hausse | RIR 0 à 4+ et qualité de vitesse (4 niveaux, sans m/s) |
| Une douleur signalée n'avait aucun effet sur la progression | Hausse possible sur un exercice douloureux | Douleur notée 0–10 : à 3/10 ou plus, plus aucune hausse pendant 14 jours |
| Aucune lecture de la tendance par exercice | Stagnations repérées à la main | 8 états par exercice, sur des séries comparables seulement |

## 2. Ce qui a changé, étape par étape

1. **1RM / TM séparés** (`StrengthMath`, `exercise_maxes.tm_kg`). TM = 90 % du 1RM (`config/training.php`).
2. **Journal des max** (`exercise_max_logs`) : chaque changement de 1RM ou de TM est noté avec sa raison.
3. **Migration de tes max** : 1RM recalculé sur tes séries réelles, TM conservé (aucune charge prescrite ne bondit). Réversible.
4. **Vraie semaine de récupération** (charges, consignes, pas d'assistance).
5. **Programme V2 sur place** : 7 séances différentes, même rotation, aucune jambe, volume réduit (146 → 101 séries par rotation, validé). La V1 est gardée en copie inactive « · V1 ».
6. **RIR et vitesse** dans la saisie des séries ; l'ancien ressenti est déduit du RIR.
7. **Microcharges** possibles par exercice (`training.increments`) et baisse de 5 % seulement après des échecs répétés.
8. **Douleur 0–10** : curseur dans le panneau douleur ; blocage des hausses (vague, TM, charge de travail) dès 3/10 sur 14 jours ; message : « Si elle est forte, nouvelle ou dure plus de 2 semaines, fais-la évaluer par un professionnel de santé. » Aucun diagnostic.
9. **Analyse par exercice** (`StrengthAnalysis`) : progression réelle, progression technique, maintien, manque de données, manque de fréquence, fatigue potentielle, stagnation probable, régression probable. Uniquement des séances lourdes (≥ 80 % du 1RM, 1 à 10 répétitions), jamais en semaine allégée, jamais de stagnation sur moins de 4 séances étalées sur 3 semaines.
10. **Page « Bilan force »** (`/bilan`, lien depuis Records) : 1RM, record réel, TM, force relative, jours depuis le dernier lourd, état, prochaine charge et la règle qui la donne, séances sur 7/14/30 jours, durée réelle d'une rotation, séries prévues par type, séries faites par muscle, poids (moyenne glissante dès 3 pesées), douleurs, forme du jour. Sommeil et chaleur ne sont pas suivis : la page le dit au lieu d'inventer.
11. **Fiabilité des données** : RIR et vitesse dans l'export CSV ; doublons possibles (même jour, au moins la moitié des séries identiques) signalés dans l'Historique, **jamais supprimés**.
12. **Rejeu de l'historique** (section 3).
13. **Ce rapport** et l'export **« Mes 7 prochaines séances, pour une IA (.md) »** dans Profil (`/profile/prochaines-seances.md`), sans prénom, e-mail ni date de naissance.

## 3. Rejeu de ton historique : ancien moteur contre nouveau

Méthode : tes 40 séances réelles du 14/10 au 17/12 rejouées dans l'ordre sur une base locale, en partant de ton calibrage du 13/10, une fois avec le code d'avant la V2 et une fois avec le code V2 (programme V1 des deux côtés pour comparer à programme égal). Avant chaque séance, on note la charge prescrite ; puis on envoie tes vraies séries.

Contrôle : l'ancien moteur retombe exactement sur les chiffres de la prod d'avant (couché 77,8, militaire 56,6). Le rejeu est donc fidèle.

Sur 183 prescriptions, **10 diffèrent** :

| Date | Exercice | Type | Ancien | V2 | Fait réellement | Raison |
|---|---|---|---|---|---|---|
| 15/11 | Couché | volume | 52,5 | 50 | 52,5 × 5 (×5) | TM plus bas que l'ancien « max » gonflé |
| 23/11 | Couché | vague | 62,5 | 60 | 62,5 × 6 | idem |
| 23/11 | Couché | suite | 57,5 | 55 | 57,5 × 2-3 | idem |
| 30/11 | Couché | volume | 55 | 52,5 | 55 × 5 (×5) | idem |
| 01/12 | Militaire | vitesse | 32,5 | 30 | 32,5 × 3 | idem |
| 03/12 | Couché | vitesse | 45 | 42,5 | 45 × 3 | idem |
| 09/12 | Tractions supination | max | +7,5 | +0 | +7,5 × 5 | semaine allégée : lourd × 0,8 |
| 14/12 | Rowing barre | max | 72,5 | 65 | 72,5 × 5 | semaine allégée : lourd × 0,8 |
| 15/12 | Couché | volume | 55 | 52,5 | 55 × 5 | TM plus bas |
| 17/12 | Militaire | vitesse | 32,5 | 30 | 35 × 3 | TM plus bas |

Fin du rejeu : couché 1RM 75 / TM 67,5 (ancien : « 77,8 »), militaire 53,8 / TM 50,9 (ancien : « 56,6 »).

**Lecture honnête** : la V2 est plus prudente de 2,5 kg sur le travail calculé en pourcentage, et tu as réussi toutes les charges de l'ancien moteur. Elle ne t'aurait donc pas fait progresser plus vite sur ces 9 semaines : elle corrige un chiffre affiché faux et des hausses non méritées, et elle laisse les hausses venir des vagues réussies. En prod, ton TM de couché a été conservé à 70 (pas 67,5) justement pour ne rien te faire perdre.

## 4. Ton état au 21/12 (page Bilan, sur tes données)

- Semaine 4/4, allégée.
- Couché, militaire, tractions, rowing : **manque de fréquence** — aucune série lourde depuis 23 à 28 jours (dernier lourd couché : 62,5 × 6 le 23/11).
- Dips : manque de données (une seule séance lourde comparable en 8 semaines).
- Après la semaine de récupération, vague tour 1 : **couché 57,5 kg × 5+**, **militaire 42,5 kg × 5+**, tractions au poids du corps × 5+.
- Priorité n° 1 : ne plus sauter les séances lourdes. Le moteur ne peut pas faire monter un TM sans vague réussie.

## 5. Limites connues

- Pas de correction d'une série déjà envoyée ; pas de statut « séance interrompue » distinct.
- Sommeil, chaleur, stress : non suivis.
- La vitesse est un ressenti en 4 niveaux, pas une mesure en m/s (pas de capteur).
- Les doublons sont détectés par une règle simple (même jour + séries identiques) : une vraie double séance identique serait aussi signalée, mais rien n'est jamais supprimé.
- L'export des 7 prochaines séances calcule les charges de la semaine en cours ; pour une séance qui tombe dans une autre phase (entrée ou sortie de semaine allégée), il l'indique au lieu d'inventer un chiffre.

## 6. Sécurité des données

- Sauvegarde de la prod (workflow `backup.yml`) avant chaque mise en ligne contenant une migration.
- Toutes les migrations V2 sont réversibles (`down()`) et rejouables (ré-exécution sans erreur).
- Aucun historique supprimé ; l'ancien programme est conservé en copie inactive.
