<!-- phil-dev source-sha256=3922aa25da9939ed2aebacafec7b82cc9c4f3ade71f0f62c42fbb1347cf521a4 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/peer-review` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-22

### Modifié

- Exige `phil/proposal-review` 0.2, la version mineure publiée le 2026-12-18, et aucune plus ancienne.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Activity`, `ActivityPolicy`, `Schedule`, `PhaseWindow` et `Phase` : les phases datées d'une activité — remise, une
  calibration facultative, évaluation et notation, sans intervalle —, une grille de critères de `phil/proposal-review`
  pour chaque évaluation, et la politique des évaluations et des notes.
- `PeerReview` : les travaux remis pendant la remise, un par auteur ; les évaluateurs répartis au hasard une seule fois,
  ou à la main ; les essais de calibration ; les évaluations par les pairs, l'autoévaluation et l'évaluation de
  l'enseignant, chacune dans sa phase ; les commentaires aux auteurs dès la notation, anonymes à moins que la politique
  révèle les évaluateurs ; les notes.
- `Allocator` et `Conflict` : la répartition équilibrée tirée d'un germe, chaque travail et chaque évaluateur avec le
  nombre demandé, jamais le propre travail d'un auteur ni un conflit déclaré, 64 brassages et 10 000 travaux au plus.
- `Calibration\CalibrationPolicy`, `Example`, `CalibrationAttempt` et `CalibrationStatus` : des exemples notés d'avance,
  l'écart de chaque essai par rapport à la référence, la tolérance et les essais, la référence montrée une fois un
  exemple réglé, et une calibration exigée avant d'évaluer des pairs.
- `Grading\Grader`, `Grades`, `WorkGrade`, `ReviewQuality`, `ParticipantGrade`, `Basis` et `Distance` : la note d'un
  travail donnée par les enseignants ou par les pairs, la qualité d'une évaluation selon son écart à une référence sous
  une `Strictness`, les évaluations sans assez de comparaisons laissées sans note, et la note finale pondérée par la
  politique.
- `Submission`, `Allocation`, `Assessment`, `AssessmentKind` et `Feedback`, avec des identifiants opaques qui ne sont
  jamais des adresses courriel, et des références et commentaires bornés.
- Le port `Contract\PeerReviewStore` et `Memory\InMemoryPeerReviewStore`.
- Les événements `SubmissionReceived`, `ReviewersAllocated`, `CalibrationAttempted` et `AssessmentSubmitted`, qui ne
  portent que des identifiants.
- Les exceptions `PeerReviewException`, `InvalidInput`, `Refused` et `NotFound`.
- Le banc d'essai de la répartition et de la notation d'un grand cours.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
