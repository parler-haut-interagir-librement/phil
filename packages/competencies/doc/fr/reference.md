<!-- phil-dev source-sha256=211a4594780e00268a402ee5395d2e19faa6b86a799ee418b9f5efde007f17e5 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Framework` | Un arbre de compétences, leurs associations et leur échelle, avec ses bornes |
| `Competency` | Une compétence : identifiant, nom, parent, code, description, adresse, règle d'agrégation |
| `Association` | Un lien typé d'une compétence à une autre, en marge de l'arbre |
| `AssociationType` | `IsRelatedTo`, `Precedes`, `IsPeerOf`, `IsPartOf`, `ExactMatchOf` ou `ReplacedBy` |
| `Origin` | `Local` ou `Case` : d'où vient un référentiel |
| `Scale` | Les niveaux ordonnés sur lesquels une compétence est évaluée, les niveaux de maîtrise tout en haut |
| `ScaleLevel` | Un niveau : code, nom, maîtrisé ou non |
| `AggregationRule` | Quand des enfants rendent une compétence maîtrisée : tous, au moins N, ou manuel |
| `AggregationKind` | `All`, `AtLeast` ou `Manual` |
| `Rating` | Un niveau atteint à un instant, et ce sur quoi il repose |
| `EvidenceKind` | `Assessment`, `Course`, `Manual`, `PriorLearning` ou `External` |
| `PriorLearningClaim` | Une demande d'acquis antérieur, acceptée par un réviseur comme une évaluation |
| `ProficiencyCalculator` | L'état de chaque compétence pour une personne, à partir de ses évaluations |
| `Proficiencies` | Ces états dans l'ordre de l'arbre, et les évaluations mises de côté |
| `Proficiency` | L'état d'une compétence : niveau, maîtrisée, source, évaluation, enfants |
| `ProficiencySource` | `Rated`, `Aggregated` ou `None` |
| `OpenBadgesAlignment` | Les entrées `alignment` Open Badges 3.0 des compétences |
| `Plan\LearningPlanTemplate` | Le modèle d'un plan : nom, référentiel, cibles |
| `Plan\LearningPlan` | Le plan d'une personne : cibles, gabarit, date d'échéance |
| `Plan\Target` | Une compétence visée par un plan, et le niveau demandé |
| `Plan\PlanEvaluator` | Vérifie un plan contre son référentiel, et l'évalue |
| `Plan\PlanProgress` | Où en est une personne dans un plan : atteintes, total, complet, restantes, en retard |
| `Plan\TargetProgress` | Où en est une personne sur une cible |
| `Import\CsvFrameworkReader` | Lit un référentiel depuis le format CSV documenté, strictement |
| `Import\CaseFrameworkReader` | Lit un référentiel depuis un paquet CASE |
| `Import\ImportResult` | Le référentiel lu depuis un paquet CASE, et ce qui a été mis de côté |
| `Exception\CompetenciesException` | Toutes les exceptions de la bibliothèque |
| `Exception\InvalidFramework` | Un référentiel, une compétence, une association ou une règle refusés |
| `Exception\InvalidScale` | Une échelle refusée, ou un niveau qu'elle ne contient pas |
| `Exception\InvalidRating` | Une évaluation ou une demande d'acquis antérieur refusée |
| `Exception\InvalidPlan` | Un plan ou un gabarit refusé, ou lu contre un autre référentiel |
| `Exception\InvalidImport` | Un fichier CSV ou un paquet CASE refusé, avec la ligne ou le membre fautif |
| `Exception\UnknownCompetency` | Une compétence qu'un référentiel ne contient pas |
