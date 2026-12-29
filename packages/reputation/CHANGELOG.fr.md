<!-- phil-dev source-sha256=eae0ebdd5b6bee87a92b1e456e7deb7584eb1cb10b3295922516fc9be91b6312 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/reputation` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `Reputation::correct()` prend une clé, `once` : la même correction envoyée deux fois sous cette clé n'est enregistrée
  qu'une fois.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.1.0-alpha - 2026-12-02

### Ajouté

- `Reputation` : `recognize()`, une fois par pair, type et sujet, jamais sa propre contribution ; `retract()`, qui
  reprend exactement ce qu'une reconnaissance a donné ; les points lus dans le registre jour après jour, points
  plafonnés jusqu'au plafond quotidien, total jamais sous le plancher ; `standingOf()` et `pointsOf()` ; le vote en
  série annulé pour la journée dès que les reconnaissances d'un même pair au même membre atteignent le seuil ;
  `correct()` par un modérateur, à la hausse ou à la baisse, avec une raison, hors plafond ; `markNotHelpful()`,
  `withdrawNotHelpful()` et `notHelpfulOf()`, un signal privé qui ne vaut aucun point ; `historyOf()`, du plus récent
  au plus ancien, sans les pairs ; `forgetVoter()` et `forgetMember()` pour un compte effacé.
- `ReputationRules` : de 1 à 32 types de reconnaissance, points de départ et plancher de 1, plafond quotidien de 200,
  seuil du vote en série de 5 et jour UTC par défaut ; `default()` pour les questions et réponses, `fromArray()` pour
  une configuration YAML ou JSON, stricte et bornée ; `RecognitionKind`, de 1 à 1000 points, plafonnés ou non.
- `Entry`, `EntryType`, `Standing`, `HistoryLine` et `ReputationChange` ; `Event\ReputationChanged` et
  `Event\SerialVotingDetected`.
- `ReputationMetric`, qui ajoute la réputation à une activité de `phil/trust-levels` comme métrique.
- `Contract\ReputationStoreInterface` et `InMemoryReputationStore`.
- `Identifier`, pour les membres, les types, les sujets et les raisons ; `Exception\ReputationExceptionInterface`,
  `InvalidReputation`, `InvalidReputationRules` et `SelfRecognitionRefused`.
- La cible de fuzzing `reputation-rules` et le banc d'essai `ReputationBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
