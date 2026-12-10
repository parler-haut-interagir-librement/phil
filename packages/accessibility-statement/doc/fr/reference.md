<!-- phil-dev source-sha256=8191d2ed379bffcd869965d2cef4c336393dfa370ed9c651f8ebdb916274dde2 -->
# Référence

| Type | Rôle |
|---|---|
| `Statement` | Une version d'une déclaration : cible, état, rétroaction, non-conformités, solutions de rechange, portée, recours, évaluation, organisation, dernière revue ; `blocking()`, `withReason()`, `reviewedOn()`, `lastEvaluatedAt()`, `toArray()`. |
| `StatementReader` | Lit une déclaration à partir de données simples ou de JSON, chaque clé vérifiée ; `moment()` lit un moment tel qu'une déclaration l'écrit. |
| `StatementGenerator` | Écrit la version suivante à partir de la version actuelle et d'un audit. |
| `ConformanceTarget` | Une version de WCAG, un niveau et le cadre qui les impose ; `covers()`, `criteria()`, `describe()`, `meets()`. |
| `Standard` | `Wcag20`, `Wcag21`, `Wcag22` ; `title()`, `url()`, `includes()`, `isAtLeast()`. |
| `Framework` | `En301549V321`, `En301549V411`, `CanAscEn301549`, `Sgqri008` ; `title()`, `url($locale)`, `language($locale)`, `requiredTarget()`. |
| `ConformanceStatus` | `Full`, `Partial`, `NonConformant` ; `derive()`. |
| `NonConformity` | Un critère de succès non respecté, avec sa raison, sa description, sa solution de rechange, sa date de correction, ses occurrences et son origine ; `failedCriteria()`. |
| `NonConformityReason` | `NonCompliance`, `DisproportionateBurden`, `OutOfScope` ; `countsAgainstConformance()`. |
| `FeedbackContact` | Courriel, téléphone, page, adresse postale, délai de réponse en jours ; `phoneUri()`. |
| `Enforcement` | La procédure, l'autorité et sa page. |
| `Evaluation` | Le moment, la méthode, les pages et le rapport de la dernière évaluation. |
| `EvaluationMethod` | `SelfAssessment`, `ThirdParty`, `Automated`. |
| `LocalizedText` | Un texte brut par étiquette de langue ; `of()`, `in()`, `has()`, `locales()`. |
| `Address` | La vérification des adresses vers lesquelles pointe une déclaration. |
| `CriterionTitles` | `french()` : les titres des critères de succès dans la traduction autorisée de WCAG 2.2 en français du W3C, par numéro. |
| `Audit\AuditResult` | Un audit : moment, pages, méthode, rapport. |
| `Audit\AuditedPage` | Une page d'un audit et son `Report`. |
| `Audit\ReportReader` | Relit le JSON d'un rapport de `phil/accessibility-check`. |
| `Contract\AuditSource` | Le port qui donne le dernier audit. |
| `Exception\AccessibilityStatementException` | Ce qu'implémente chaque exception de la bibliothèque. |
| `Exception\InvalidStatement` | Une déclaration, une partie ou des données qui ne peuvent être publiées ou lues. |
| `Exception\InvalidReport` | Un rapport qui ne peut pas être relu. |
