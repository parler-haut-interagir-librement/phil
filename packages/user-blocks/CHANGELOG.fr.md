<!-- phil-dev source-sha256=23c1e33bb43225e3bfb0cad014a1ec6ae20a9ad7e7c67e275d241ca0e6d6bdd7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/user-blocks` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Corrigé

- Un filtre dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart
  était d'une heure.

## 0.1.0-alpha - 2026-12-02

### Ajouté

- `UserBlocks` : `mute()`, `ignore()` et `block()` un membre, chaque mesure contenant la précédente ; `restrict()` un
  membre, un groupe ou un domaine, un groupe ou un domaine mis en sourdine ou ignoré, jamais bloqué ; pour de bon ou
  jusqu'à un moment après maintenant ; jamais soi-même ; 10 000 restrictions par membre au plus ; `lift()`,
  `restrictionOn()` et `restrictionsOf()`, les mesures terminées n'étant plus lues.
- `canInteract()` : un blocage, par l'un ou l'autre membre, refuse toute interaction, dans les deux sens ; un
  ignorement refuse les messages directs du membre ignoré.
- `recipientsToNotify()` et `notifies()` : les destinataires qui mettent en sourdine, ignorent ou bloquent l'auteur, le
  groupe ou un domaine, ceux dont le filtre masquant des notifications correspond, et ceux que l'auteur bloque, sont
  écartés ; trois lectures du magasin pour jusqu'à 1 000 destinataires.
- Filtres de mots-clés : `addFilter()`, `updateFilter()`, `removeFilter()` et `filtersOf()`, 50 par membre au plus ;
  `FilterDefinition`, 1 à 30 `Keyword` comparés sans égard à la casse, comme mots entiers ou n'importe où, dans les
  contextes de `Context`, avertissant ou masquant selon `FilterAction`, pour de bon ou de 5 minutes à environ 10 ans ;
  `fromArray()` strict et borné, `toArray()` ; `KeywordFilter`, ses mots-clés compilés une fois en une seule expression
  régulière guillemetée.
- `ViewerFilter`, issu de `viewerFilter()` : les mesures et les filtres d'un membre compilés une fois par requête ;
  `decide()` donne un `Verdict` — montré, derrière des avertissements nommant les filtres, ou masqué avec
  `HiddenBecause` —, le contenu du spectateur lui-même toujours montré ; `notifies()`.
- `Target`, `TargetKind`, un domaine valant pour tous les hôtes en dessous, `domainOf()` pour une adresse lue par
  `phil/url` ; `Restriction`, `RestrictionLevel`, `Interaction`, `Content`, `Visibility`.
- `forgetMember()` pour un compte effacé ; `purgeExpired()` pour une tâche planifiée.
- `Event\RestrictionAdded` et `Event\RestrictionLifted`, avec des identifiants seulement.
- `Contract\UserBlocksStoreInterface` et `InMemoryUserBlocksStore`.
- `Identifier`, pour les membres, les groupes et les domaines ; `Exception\UserBlocksExceptionInterface`,
  `InvalidUserBlock`, `SelfRestrictionRefused` et `RestrictionLimitReached`.
- La cible de fuzzing `filter-definition` et le banc d'essai `UserBlocksBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
