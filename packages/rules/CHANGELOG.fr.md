<!-- phil-dev source-sha256=a9c899a145c2db7b40e1843fd8c39b97e2f02691f783ccb7547e1e2d7de0451e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/rules` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-27

### Ajouté

- L'arbre des conditions, `All`, `Any`, `Not` et `Leaf`, vérifié en une `Rule` selon un registre de types de condition
  et des `Limits` : les types inconnus, les opérandes refusés, les `All` ou `Any` vides et les autres classes de nœud
  refusés à la construction de la règle.
- `ConditionType`, `ConditionTypes` et les schémas d'opérandes, `Operand`, `OperandKind`, `OperandSchema` et
  `Operands` : des noms de type stables, dix sortes d'opérandes avec leurs bornes, les opérandes inconnus et manquants
  refusés, `describe()` pour les constructeurs de règles et les descriptions d'API.
- Les types intégrés `fact.equals`, `fact.in`, `fact.contains`, `fact.compare`, `fact.present` et `date.compare`.
- `FactSource` et `Facts` : les faits passés par l'appelant, comme valeurs ou comme fermetures calculées une fois, à la
  première lecture.
- L'évaluation avec court-circuit, `Result`, `Step`, `Verdict`, `Outcome` et `NodeKind` : la trace de chaque condition
  évaluée ou sautée, avec le JSON Pointer de son nœud, et les feuilles qui ont décidé de la réponse.
- Des `Limits` sur les octets, la profondeur, les conditions et les évaluations d'une règle, avec `LimitExceeded`
  au-delà de chaque borne.
- La forme JSON versionnée, `RuleReader` et `RuleWriter` : une lecture stricte, une écriture canonique qui se relit à
  l'identique, et l'empreinte d'une règle.
- Les exceptions `RulesException`, `InvalidRule`, `LimitExceeded`, `InvalidConditionType`, `InvalidLimit`,
  `MissingFact` et `MissingOperand`.
- La cible de fuzz du lecteur et le banc d'essai de la lecture et de l'évaluation.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
