<!-- phil-dev source-sha256=19ddd5373230f4c81653883c0bf57f55d7b11388e4db28c59f4ae169c4fb5559 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/page-protection` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Corrigé

- La documentation dit qu'un nom écrit dans une raison survit à l'effacement du membre.

## 0.1.1-alpha - 2026-12-16

### Sécurité

- Exige `phil/content-access` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `ProtectionDecider` : chaque protection qui tient passée, la plus stricte d'abord, chaque niveau évalué une fois par
  décision ; la protection qui arrête montrée, ou la plus stricte quand la personne passe ; la cascade de la
  modification depuis les pages qui incluent, 8 niveaux et 256 pages au plus, chaque page une fois, lues en un appel au
  magasin.
- `Protections` : protéger, changer et lever, en demandant le niveau des personnes qui protègent, le niveau posé et le
  niveau en place ; un niveau retiré du catalogue changé ou levé seulement par le plus strict ; `journalOf()`,
  `purgeExpired()` par lots de 500, 1 000 au plus, et `forgetMember()`.
- `Protection`, avec une raison obligatoire de 1 à 500 caractères, une fin facultative, son début inclus et sa fin
  exclue ; `Gesture` (`Edit`, `Move`, `Delete`, `Create`) et `Subject`, avec `title:<slug>` pour la création.
- `Level` et `Levels` : des règles de `phil/rules` sur les conditions de `phil/content-access`, de 1 à 32 niveaux
  classés par leur ordre, un niveau retiré plus strict que tout autre.
- `ProtectionDecision`, `JournalEntry` et `JournalAction`.
- `Contract\ProtectionStoreInterface`, `Contract\JournalInterface`, `Contract\InclusionsInterface` et leurs
  implémentations en mémoire.
- `Event\PageProtected`, `Event\ProtectionLifted` et `Event\ProtectionExpired`, aux identifiants seuls.
- `Exception\PageProtectionExceptionInterface`, `InvalidProtection`, `InvalidLevels`, `ProtectionRefused` et
  `UnknownProtection`.
- Le banc `PageProtectionBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
