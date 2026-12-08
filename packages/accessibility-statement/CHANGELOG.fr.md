<!-- phil-dev source-sha256=2f34c8351d936b5329887ea68a747a713a1322ea9bbad939b8e8f3682ffcfb50 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/accessibility-statement` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- Le courriel d'un `FeedbackContact` est vérifié par `phil/email-address` au lieu du `FILTER_VALIDATE_EMAIL` de PHP,
  comme dans les autres paquets PHIL : une adresse dont le domaine est dans une autre écriture,
  `andre@exemple.québec`, est acceptée ; une partie entre guillemets avant le @, une adresse IP pour un domaine et une
  espace autour de l'adresse sont refusées. Exige `phil/email-address` 0.1.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `Statement` : une version d'une déclaration d'accessibilité, jamais modifiée une fois publiée — son numéro, sa
  publication, son `ConformanceTarget`, son `ConformanceStatus`, son `FeedbackContact`, ses non-conformités (au plus
  1 000), ses solutions de rechange (au plus 50), sa portée, son `Enforcement`, son `Evaluation` et son organisation — ;
  refusée quand le statut contredit les non-conformités, qu'un critère se trouve hors de la cible ou que l'évaluation
  suit la publication ; `blocking()`, `withReason()`, `lastEvaluatedAt()`.
- `ConformanceTarget` et `Standard` : WCAG 2.0, 2.1 et 2.2 aux niveaux A, AA et AAA de `phil/accessibility-check`, les
  critères que mesure chacun dans l'ordre de leurs numéros, son nom et la recommandation du W3C.
- `ConformanceStatus` : totale, partielle, non conforme ; `derive()` donne le statut que soutiennent les
  non-conformités, non conforme au-delà de la moitié des critères de la cible.
- `NonConformity` et `NonConformityReason` : un critère de succès non satisfait, pour non-conformité, charge
  disproportionnée ou contenu hors du champ — ce dernier ne comptant pas contre la conformité —, avec sa description, sa
  solution de rechange, sa date de correction, ses occurrences et si un audit l'a trouvé ; `failedCriteria()`.
- `FeedbackContact`, `Enforcement`, `Evaluation` et `EvaluationMethod` : un courriel, un téléphone, une page ou une
  adresse postale et les jours pour répondre ; la procédure, l'autorité et sa page ; le moment, la méthode, les pages et
  le rapport de la dernière évaluation.
- `LocalizedText` : un texte brut par étiquette de langue, jusqu'à 32 langues et 10 000 caractères, trouvé par locale,
  par langue principale, par langue de repli, puis le premier ; `Address` : une adresse `https://` ou un chemin du
  site, rien d'autre, l'adresse lue par `phil/url` : un hôte international accepté, les informations d'utilisateur, une
  adresse IP, `localhost` et un nom simple refusés.
- `StatementReader` et `Statement::toArray()` : une déclaration en données simples ou en JSON (1 Mio, 16 niveaux) et
  inversement, chaque clé vérifiée, les valeurs par défaut de WCAG 2.2 AA et le statut dérivé, les moments sous forme de
  date ou de date et heure avec son décalage.
- `StatementGenerator` : la version suivante à partir de la version courante et d'un audit — les non-conformités
  écrites à la main gardées, celles de l'audit précédent remplacées par une par critère de la cible échoué à la gravité
  minimale, avec leurs occurrences et ce qui en a été écrit, le statut dérivé et l'évaluation de l'audit.
- `Audit\AuditResult`, `Audit\AuditedPage` et `Contract\AuditSource` : le dernier audit du contenu, ses pages et leurs
  rapports, et le port qui le donne.
- `Audit\ReportReader` : les rapports JSON de `phil/accessibility-check` relus en `Report`, en deçà de 5 Mio, de 8
  niveaux et de 50 000 entrées.
- `CriterionTitles::french()` et `data/wcag-2.2-success-criteria.fr.json` : les titres français des critères de succès
  de WCAG 2.2 tirés de la traduction autorisée du W3C, sous la W3C Document License, crédités dans `data/NOTICE.md`.
- `Exception\AccessibilityStatementException`, `InvalidStatement` avec une clé de raison, et `InvalidReport`.
- Les cibles de fuzz `statement-reader` et `report-reader`.
