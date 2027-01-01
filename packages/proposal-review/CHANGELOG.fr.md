<!-- phil-dev source-sha256=8b679350338e81af2a5074d0358a5d285447929ddaf0a43cd369d04365f05b38 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/proposal-review` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Corrigé

- L'évaluation d'une personne du jury qui déclare un conflit d'intérêts après avoir noté ne compte plus : elle est
  gardée, mais écartée de la note, du nombre d'évaluations et du maximum permis. Un classement déjà calculé peut
  changer.
- `PairwiseVoting::vote()` refuse le vote qu'une personne a déjà donné sur une paire ; l'autre choix le remplace. Un vote
  répété comptait chaque fois.

### Modifié

- Les notes par paires comptent le dernier vote de chaque votant sur chaque paire, et mettent de côté les votes d'un
  votant qui a depuis déclaré un conflit avec l'une des deux propositions : celles d'une campagne qui a de tels votes
  changent. Le journal garde chaque vote.

## 0.2.1-alpha - 2026-12-29

### Corrigé

- `Scoring::aggregate()`, et avec elle la note d'un `Standing`, ne dépend plus de l'ordre des évaluations : les notes
  s'additionnent dans un ordre fixe, et la moyenne ou la médiane est arrondie à neuf décimales. Les mêmes notes données
  par les juges dans un autre ordre pouvaient différer au dernier bit et départager une égalité, et une seule
  inscription gagnait un prix qu'elle devait partager.

## 0.2.0-alpha - 2026-12-18

### Ajouté

- `ReviewBoard::revise()` : la correction d'un auteur, pendant le dépôt ou l'évaluation, donne à la proposition une
  nouvelle révision et la renvoie dans la file d'évaluation, aussi aux évaluateurs qui en ont noté une précédente ;
  `Event\ProposalRevised`. `Proposal` et `Review` portent leur révision ; les avis des révisions précédentes restent
  comme historique et ne comptent plus dans le classement, le maximum d'avis ni « enregistrer et suivant ». Une
  annotation du comité n'est pas une révision.

### Modifié

- Exige la dernière mineure de chaque dépendance (`symfony/polyfill-php86` 1.43), et de chaque dépendance de
  développement (`doctrine/dbal` 4.6).
- Les magasins DBAL gardent une colonne `revision` dans les tables `proposal` et `review` : l'ajouter, à 1, aux tables
  bâties par la 0.1.0-alpha.

### Sécurité

- Le texte des intervenants s'affiche échappé : un test échoue si un gabarit du paquet, ou un exemple Twig de sa
  documentation, emploie `|raw`, `{% apply raw %}` ou `{% autoescape false %}` (pretalx GHSA-5948-5q78-cvg6). La
  documentation demande la même chose aux applications.
- Une proposition corrigée ne garde plus les notes données à son texte précédent.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Campaign`, `Schedule`, `PhaseWindow` et `Phase` : des phases datées et contiguës — soumission, évaluation, réponse
  des auteurs, délibération — gardées en UTC, lues sur une horloge PSR-20.
- `Criterion`, `Score` et `Scoring` : des critères pondérés sur leurs propres échelles, le score d'une évaluation de 0 à
  1, et son agrégation par moyenne ou par médiane.
- `ReviewPolicy` : l'évaluation à l'aveugle, le minimum et le maximum d'évaluations, `Aggregation`, la `Visibility` des
  évaluations des autres, les évaluateurs assignés seulement.
- `ReviewBoard` : les propositions déposées pendant la soumission ; les conflits d'intérêts par proposition ou par
  auteur ; l'assignation manuelle et équilibrée ; les évaluations vérifiées d'après les critères ; « enregistrer et
  suivant » ; les évaluations et les auteurs montrés selon la politique ; la fenêtre de réponse des auteurs ; le
  classement trié par `\SortDirection` ; les décisions consignées pendant la délibération et appliquées ensemble.
- `Pairwise\PairwiseVoting` : des paires tirées pour équilibrer l'exposition, jamais répétées pour un votant, les
  conflits laissés de côté ; les votes dans un journal numéroté en ajout seulement ; les scores par
  `Pairwise\BradleyTerry`, reproductibles à partir du journal.
- Des événements avec des identifiants seulement : `PhaseChanged`, `ReviewSubmitted`, `DecisionRecorded`,
  `DecisionsApplied`, `PairwiseVoteCast`.
- Quatre ports de stockage sous `Contract\`, avec des adaptateurs en mémoire et sur Doctrine DBAL : des tables
  construites à partir de leur propre schéma sous un préfixe vérifié, les identifiants comparés octet pour octet, les
  instants comme texte UTC, les votes numérotés de nouveau quand une autre requête a pris le numéro, les rangées que les
  stockages n'ont pas écrites refusées.
- Les identifiants qui ressemblent à une adresse courriel sont refusés.
- Un banc d'essai du classement, de l'ajustement de Bradley–Terry et du tirage des paires.
- La documentation dans `doc/` : installation, usage, vote par paires, algorithmes et leurs garanties, stockage,
  événements, sécurité, points d'extension, tests et référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
