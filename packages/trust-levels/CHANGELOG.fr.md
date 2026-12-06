<!-- phil-dev source-sha256=be900482b02f7ff8995419d53929e3937f7501d19765b0080f91b5814e6abaee -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/trust-levels` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Corrigé

- La documentation renvoie à `phil/trust-levels-bundle` pour l'adaptateur de `TrustedHiders` et pour le bundle
  Symfony, au lieu de montrer comment écrire l'adaptateur et d'annoncer le bundle comme non écrit : le README,
  [Privilèges](doc/fr/privileges.md) et [Points d'extension](doc/fr/extension-points.md).

## 0.1.0-alpha - 2026-12-02

### Ajouté

- `TrustLevels` : le niveau d'un membre, consigné ou le niveau d'entrée ; `allows()` et `require()` d'un privilège, un
  privilège que l'échelle ne nomme pas étant refusé à tous ; `isNewcomer()` ; `evaluate()`, qui monte de plusieurs
  niveaux à la fois, garde un niveau qui n'est plus gardé pendant son délai de grâce, puis tombe au plus haut niveau
  gardé ; `grant()` comme plancher, `restrict()` comme plafond appliqué sur-le-champ, `release()`, chacun avec qui,
  pourquoi et quand ; un niveau ou une épingle que l'échelle n'a plus est lu comme le niveau d'entrée ou comme aucune
  épingle.
- `TrustLadder` : de 1 à 16 niveaux nommés à partir du niveau d'entrée, 64 privilèges au plus, une période des
  nouveaux venus de trois jours et un délai de grâce de trente jours par défaut ; `default()` pour une communauté,
  `fromArray()` pour une configuration YAML ou JSON, stricte et bornée ; `Level`, avec les exigences pour l'atteindre
  et de plus basses pour le garder, son propre délai de grâce, ou accordé à la main seulement ; `Requirement` et
  `RequirementKind` sur les comptes d'actes et l'ancienneté du compte ; `Activity`, 64 métriques au plus ; `Duration`,
  ISO 8601 jusqu'à dix ans ; `Privilege`, les noms de l'échelle par défaut.
- `TrustState`, `Pin`, `PinKind`, `TrustChange`, avec les privilèges ouverts et fermés, et `ChangeReason` ;
  `Event\TrustLevelChanged`, distribué après l'enregistrement d'un changement.
- `Pseudonyms` : un identifiant par contexte et par membre, tiré d'un HMAC-SHA-256 sous une clé d'au moins 32 octets,
  pour les membres dont le niveau ouvre `pseudonym` ou un autre privilège ; consigné une seule fois,
  `Event\PseudonymAssumed` ; `unmask()` par un modérateur avec une raison, `Event\PseudonymUnmasked` ; `Pseudonym` et
  `PseudonymRecord`.
- `Contract\TrustStoreInterface`, `InMemoryTrustStore`, `Contract\PseudonymStoreInterface` et
  `InMemoryPseudonymStore`.
- `Identifier`, pour les membres, les noms, les contextes et les raisons ; `Exception\TrustLevelsExceptionInterface`,
  `InvalidTrustLevel`, `InvalidTrustLadder`, `PrivilegeMissing` et `UnknownPseudonym`.
- La cible de fuzzing `trust-ladder` et le banc d'essai `TrustLevelsBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
