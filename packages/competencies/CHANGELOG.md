# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/competencies` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.5-alpha.

### Security

- Requires `phil/import-wizard` 0.3.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- Requires `phil/import-wizard` 0.3, the minor version published on 2026-12-11, and no earlier one.

### Security

- Requires `phil/import-wizard` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/import-wizard` 0.2.0-alpha, which bounds the cells of a whole file and reads its rows one at a time;
  earlier versions are no longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-29

### Added

- `Framework` and `Competency`: a tree of competencies with stable identifiers, siblings in their order, codes,
  descriptions and URLs, read parents first; at most 10 000 competencies, 32 levels deep and 50 000 associations;
  duplicates, missing parents, cycles and unreachable rules refused with `InvalidFramework`.
- `Association` and `AssociationType`: typed links beside the tree, with the names CASE gives them.
- `Scale` and `ScaleLevel`: from 2 to 20 ordered levels, the proficient ones at the top, and `Scale::binary()`.
- `AggregationRule` and `AggregationKind`: all children, at least N of them, or manual, written `all`, `at-least:N` or
  `manual`.
- `Rating` and `EvidenceKind`: the level a person reached at an instant and what it rests on, identifiers only.
- `PriorLearningClaim`: a claim with the identifiers of its documents, accepted by a reviewer other than the learner.
- `ProficiencyCalculator`, `Proficiencies`, `Proficiency` and `ProficiencySource`: the state of every competency for
  one person, from their latest ratings and the aggregation rules, with the ratings set aside.
- `Plan\LearningPlanTemplate`, `Plan\LearningPlan` and `Plan\Target`: templates of targets, plans copied from them and
  adjusted, required levels distinct from proficiency, due dates.
- `Plan\PlanEvaluator`, `Plan\PlanProgress` and `Plan\TargetProgress`: plans checked against their framework, and the
  progress of each target, completion and lateness.
- `OpenBadgesAlignment`: the Open Badges 3.0 `alignment` entries of the competencies an achievement recognizes.
- `Import\CsvFrameworkReader`: the documented CSV format, English and French headers, read by phil/import-wizard
  within its bounds, strictly.
- `Import\CaseFrameworkReader` and `Import\ImportResult`: a CASE package of 1EdTech read as a framework, with what the
  model does not hold counted by reason.
- The exceptions `CompetenciesException`, `InvalidFramework`, `InvalidScale`, `InvalidRating`, `InvalidPlan`,
  `InvalidImport` and `UnknownCompetency`.
- The fuzz targets of the CSV and CASE readers, and the benchmark of the calculator and the CASE reader.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
