<!-- phil-dev source-sha256=3482dba747f65580fac9e03ab4047af47b9c5e291a565749cda69574be50b726 -->
# Notation

`PeerReview::grades()` lit le stockage et donne des `Grades` : un `WorkGrade` par remise et un `ParticipantGrade` par
auteur et par correcteur, chaque partie de 0 à 1 et chacune avec ce sur quoi elle repose. `Grader` fait l'arithmétique
indépendamment de tout stockage, pour une application qui note à partir de ses propres données. Les enseignants lisent
les notes à n'importe quelle phase et décident du moment où les participants les voient.

## La note d'un travail

| Fondement | Quand | Score |
|---|---|---|
| `Teacher` | `teacherPrevails` et un enseignant a évalué le travail | Les scores des enseignants, agrégés |
| `Peers` | Sinon, avec au moins une évaluation comptée | Les scores des pairs, agrégés selon la politique ; les enseignants comptent comme des pairs quand ils ne l'emportent pas |
| `TooFew` | Personne n'a évalué le travail | null |

Le score de chaque évaluation est le score pondéré de sa grille. L'évaluation qu'un auteur fait de son propre travail ne
compte jamais dans la note du travail. `WorkGrade::$assessments` est le nombre d'évaluations comptées.

## La qualité d'une correction

Chaque évaluation par un pair ou par soi-même est comparée à une référence, critère par critère, chacun ramené à 0–1
sur sa propre échelle :

| Fondement | Référence |
|---|---|
| `Teacher` | L'évaluation des enseignants sur le même travail, quand elle l'emporte |
| `Peers` | Les autres évaluations du même travail — pairs, et enseignants quand ils ne l'emportent pas —, agrégées critère par critère, quand il y en a au moins `minimumComparisons` |
| `TooFew` | Aucune référence : la correction n'est pas notée, plutôt que notée sur trop peu |

L'écart est la moyenne pondérée, sur les critères, de la différence entre la correction et la référence : 0 pour les
mêmes scores, 1 pour les extrémités opposées de chaque échelle. La rigueur le transforme en qualité,
`1 - facteur × écart`, jamais sous 0 :

| Rigueur | Facteur | La qualité atteint 0 à un écart de |
|---|---|---|
| `Lax` | 1 | 1 |
| `Fair` | 2 | 0,5 |
| `Strict` | 3 | un tiers |

`ReviewQuality` garde la référence, l'écart et la qualité, pour qu'on dise à un correcteur pourquoi, et pas seulement
combien. Les évaluations des enseignants sont des références et ne reçoivent aucune qualité.

## La note finale

| Partie | Valeur |
|---|---|
| `work` | La note de la remise du participant ; null sans remise, ou quand personne ne l'a évaluée |
| `reviews` | La qualité moyenne de ses corrections notées ; null sans aucune |
| `final` | `workWeight` % du travail et le reste des corrections ; quand un poids est de 100 %, cette partie seule ; null tant qu'une partie qui compte est manquante |
| `missingReviews` | Les travaux qui lui ont été attribués et qu'il n'a pas évalués |
| `calibrated` | S'il était d'accord sur chaque exemple d'étalonnage ; null sans étalonnage |

Un participant qui n'a rien corrigé n'a pas de `reviews`, donc pas de note `final` sous un poids partagé : c'est
l'enseignant qui décide, `missingReviews` en main, plutôt que la bibliothèque qui compte un zéro.
