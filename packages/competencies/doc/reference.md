# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Framework` | A tree of competencies, their associations and their scale, with its bounds |
| `Competency` | A competency: identifier, name, parent, code, description, URL, aggregation rule |
| `Association` | A typed link from one competency to another beside the tree |
| `AssociationType` | `IsRelatedTo`, `Precedes`, `IsPeerOf`, `IsPartOf`, `ExactMatchOf` or `ReplacedBy` |
| `Origin` | `Local` or `Case`: where a framework comes from |
| `Scale` | The ordered levels a competency is rated on, the proficient ones at the top |
| `ScaleLevel` | A level: code, name, proficient or not |
| `AggregationRule` | When children make a competency proficient: all, at least N, or manual |
| `AggregationKind` | `All`, `AtLeast` or `Manual` |
| `Rating` | A level reached at an instant, and what it rests on |
| `EvidenceKind` | `Assessment`, `Course`, `Manual`, `PriorLearning` or `External` |
| `PriorLearningClaim` | A claim of prior learning, accepted by a reviewer as a rating |
| `ProficiencyCalculator` | The state of every competency for one person, from their ratings |
| `Proficiencies` | Those states in the order of the tree, and the ratings set aside |
| `Proficiency` | The state of one competency: level, proficient, source, rating, children |
| `ProficiencySource` | `Rated`, `Aggregated` or `None` |
| `OpenBadgesAlignment` | The Open Badges 3.0 `alignment` entries of competencies |
| `Plan\LearningPlanTemplate` | The model of a plan: name, framework, targets |
| `Plan\LearningPlan` | The plan of one person: targets, template, due date |
| `Plan\Target` | A competency a plan aims at, and the level it asks for |
| `Plan\PlanEvaluator` | Checks a plan against its framework, and evaluates it |
| `Plan\PlanProgress` | Where a person stands on a plan: met, total, complete, remaining, overdue |
| `Plan\TargetProgress` | Where a person stands on one target |
| `Import\CsvFrameworkReader` | Reads a framework from the documented CSV format, strictly |
| `Import\CaseFrameworkReader` | Reads a framework from a CASE package |
| `Import\ImportResult` | The framework read from a CASE package, and what was set aside |
| `Exception\CompetenciesException` | Every exception of the library |
| `Exception\InvalidFramework` | A framework, competency, association or rule refused |
| `Exception\InvalidScale` | A scale refused, or a level it does not hold |
| `Exception\InvalidRating` | A rating or a claim of prior learning refused |
| `Exception\InvalidPlan` | A plan or a template refused, or read against another framework |
| `Exception\InvalidImport` | A CSV file or a CASE package refused, with the line or the member at fault |
| `Exception\UnknownCompetency` | A competency a framework does not hold |
