<!-- phil-dev source-sha256=265674aa345191e56091402b95f17b72def52db82ab8f0ab8641652c478182e9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/competencies` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.5-alpha.

### Sécurité

- Exige `phil/import-wizard` 0.3.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.4-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Exige `phil/import-wizard` 0.3, la version mineure publiée le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `phil/import-wizard` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/import-wizard` 0.2.0-alpha, qui borne les cellules d'un fichier entier et en lit les lignes une à la fois
  ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Framework` et `Competency` : un arbre de compétences aux identifiants stables, les sœurs dans leur ordre, des codes,
  des descriptions et des URL, lu parents d'abord ; 10 000 compétences, 32 niveaux de profondeur et 50 000 associations
  au plus ; les doublons, les parents manquants, les cycles et les règles inatteignables refusés avec
  `InvalidFramework`.
- `Association` et `AssociationType` : des liens typés à côté de l'arbre, avec les noms que CASE leur donne.
- `Scale` et `ScaleLevel` : de 2 à 20 niveaux ordonnés, les niveaux de maîtrise en haut, et `Scale::binary()`.
- `AggregationRule` et `AggregationKind` : tous les enfants, au moins N d'entre eux, ou manuel, écrits `all`,
  `at-least:N` ou `manual`.
- `Rating` et `EvidenceKind` : le niveau qu'une personne a atteint à un instant et ce sur quoi il repose, identifiants
  seulement.
- `PriorLearningClaim` : une demande avec les identifiants de ses documents, acceptée par un évaluateur autre que
  l'apprenant.
- `ProficiencyCalculator`, `Proficiencies`, `Proficiency` et `ProficiencySource` : l'état de chaque compétence pour une
  personne, à partir de ses dernières évaluations et des règles d'agrégation, avec les évaluations mises de côté.
- `Plan\LearningPlanTemplate`, `Plan\LearningPlan` et `Plan\Target` : des modèles de cibles, des plans copiés depuis eux
  et ajustés, des niveaux requis distincts de la maîtrise, des échéances.
- `Plan\PlanEvaluator`, `Plan\PlanProgress` et `Plan\TargetProgress` : les plans vérifiés contre leur référentiel, et la
  progression de chaque cible, l'achèvement et le retard.
- `OpenBadgesAlignment` : les entrées `alignment` d'Open Badges 3.0 des compétences qu'une réussite reconnaît.
- `Import\CsvFrameworkReader` : le format CSV documenté, en-têtes en anglais et en français, lu par phil/import-wizard
  dans ses limites, strictement.
- `Import\CaseFrameworkReader` et `Import\ImportResult` : un paquet CASE de 1EdTech lu comme un référentiel, avec ce que
  le modèle ne retient pas compté par raison.
- Les exceptions `CompetenciesException`, `InvalidFramework`, `InvalidScale`, `InvalidRating`, `InvalidPlan`,
  `InvalidImport` et `UnknownCompetency`.
- Les cibles de fuzzing des lecteurs CSV et CASE, et le banc d'essai du calculateur et du lecteur CASE.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
