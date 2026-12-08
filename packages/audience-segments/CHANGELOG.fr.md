<!-- phil-dev source-sha256=f8cac7c5a9e85e7a795e2a1a1aa6f99d72f7184e05eecb0065f062400da2b57e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/audience-segments` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `Segment` : une règle nommée de phil/rules sur le fait `member`, avec un identifiant opaque ; les types de condition
  qui devinent des traits, notent des comportements ou lisent les ouvertures et les clics refusés d'après les mots de
  leur nom.
- `SegmentJson` : le langage de requête partagé par l'API et un constructeur de segments, la forme JSON versionnée de
  phil/rules avec le nom du segment, lue strictement, écrite canoniquement, avec l'empreinte de sa règle.
- Les types de condition d'audience `ticket.holder`, `date.participant`, `selection.member`, `purchase.made`,
  `supporter.active` et `person.tagged`, enregistrés par `AudienceConditions` pour les ports donnés, avec
  `PurchaseFilter`.
- Les ports `Audience`, `Exclusions`, `Participation`, `Purchases`, `Supporters`, `PeopleTags` et `MembershipStore`,
  vérifiés pour l'ordre, la taille et les identifiants par `PortContractViolated`.
- `Segments` : un membre avec la raison dans `Membership`, des pages bornées d'un segment dynamique dans `MemberPage`,
  et `FrozenList`, les membres à une date avec l'empreinte de la règle, lus par pages ; les exclusions globales retirées
  avant chaque règle, les calculs complets bornés par `SegmentTooLarge`.
- `Recalculation` et `RecalculationReport` : les membres enregistrés comparés côte à côte avec l'audience, les
  changements écrits par lots, `MemberEntered` et `MemberLeft` publiés avec des identifiants seulement, la date de
  l'exécution inscrite.
- Les exceptions `AudienceSegmentsException`, `InvalidSegment`, `SegmentTooLarge` et `PortContractViolated`.
- Le banc d'essai du gel d'un segment.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
