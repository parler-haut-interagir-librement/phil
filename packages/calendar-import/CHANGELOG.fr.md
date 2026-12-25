<!-- phil-dev source-sha256=7bd42bbd1e730e4be7eacfa52502616a84e3a6f9ec97ddda0c60c1a85e66b510 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/calendar-import` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

**À faire en mettant à niveau** : faites garder `SourceState::$version` à votre `SourceStateStore` et faites-lui dire
s'il a enregistré, comme le montrent les [Points d'extension](doc/fr/extension-points.md#garder-létat-dune-source) ; les
états déjà gardés sont à 0.

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- **Rupture.** De deux rafraîchissements d'une source au même moment, le plus lent remplaçait l'instantané du plus rapide
  par une lecture plus ancienne, et les deux annonçaient les mêmes changements, qu'une application écrivait deux fois.
  `SourceState` a une `version`, et `SourceStateStore::save()` rend un `bool` : il n'écrit que par-dessus la version dont
  l'état est issu. Le rafraîchissement qui en trouve un autre enregistré avant lui donne un `ImportOutcome` qui est
  `superseded`, sans changement ni brouillon, avec l'état gardé.
- Chaque ligne d'un texte était lue avant qu'une borne sur son contenu s'applique : 1 Mo de lignes courtes prenait 75 Mo
  de mémoire. Les lignes sont maintenant lues une à la fois, et `ReaderLimits` gagne `lines`, 200 000 par défaut et
  5 000 000 au plus, nommée par `Limit::Lines`. Une application qui a relevé `events` relève `lines` aussi. La première
  erreur d'un texte est maintenant la première dans son ordre, borne ou faute (audit P-33).
- Un `TZID` que le lecteur ne connaît pas était cherché de nouveau à chaque événement qui le nomme, une fois pour chacun
  de ses segments, jusqu'à 255. Il est maintenant cherché une seule fois, et seuls ses trois derniers segments sont
  essayés, autant qu'en a le plus long nom IANA (audit P-78).

## 0.2.3-alpha - 2026-12-22

### Corrigé

- Une `DURATION` en heures, minutes ou secondes et l'intervalle d'un rafraîchissement durent le temps prévu autour d'un
  changement d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

## 0.2.2-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- `IcsUrlSource::create()` prend `resolve`, des adresses fixées pour des noms d'hôte, que `SafeHttpClient` vérifie
  toujours contre les réseaux privés.

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

### Sécurité

- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées. Un hôte sans adresse échoue maintenant comme injoignable plutôt que refusé.

## 0.1.4-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.3-alpha - 2026-12-08

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- Un échec de `IcsUrlSource` nomme le flux par la seule origine de son adresse, `/…` tenant lieu de son chemin, de sa
  requête et de son fragment, là où il gardait le chemin : un flux privé de Google Agenda y contient une adresse
  courriel et un jeton, que l'état d'une source gardait comme message de l'échec. Exige `phil/url` 0.1.6-alpha ; les
  versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-29

### Sécurité

- Les messages de `SourceUnavailable` venant de `IcsUrlSource`, que l'état garde comme message de l'échec, nomment le
  flux par son adresse sans sa requête ni son fragment (`?…`) : le secret d'un flux privé n'atteint plus l'état, un
  journal ou un écran des échecs.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- `ICalendarReader` : les événements d'un texte iCalendar (RFC 5545), lus strictement et dans les `ReaderLimits`
  (octets, événements, octets d'une ligne dépliée, profondeur, composants), un texte au-delà d'une borne refusé avec
  `LimitExceeded` qui la nomme ; les lignes dépliées, les paramètres décodés (RFC 6868), les textes déséchappés et gardés
  en texte brut ; `UID`, `SEQUENCE`, `LAST-MODIFIED`, `DTSTAMP`, `DTSTART`, `DTEND`, `DURATION`, `SUMMARY`,
  `DESCRIPTION`, `LOCATION`, `URL` par `phil/url`, `STATUS`, `CATEGORIES`, `RRULE`, `RDATE` et `EXDATE` par
  `phil/recurrence`, `RECURRENCE-ID` ; les fuseaux par nom IANA, nom Windows ou un `VTIMEZONE` simple ; un événement
  illisible refusé seul avec son `Rejection` ; les doublons d'un UID résolus au plus récent ; les événements privés et
  confidentiels refusés.
- `EventSource`, le port d'une source, et `IcsUrlSource`, un flux lu par son adresse au moyen de `phil/safe-http`
  (`webcal://` lu comme `https://`, aucun réseau privé, des redirections bornées, des lectures conditionnelles par
  `ETag` et `Last-Modified`), avec `CalendarSource`, `FetchValidators`, `Fetched`, `FailureKind` et
  `SourceUnavailable`.
- `SourceEvent` et `EventVersion` (`SEQUENCE`, `LAST-MODIFIED`, les empreintes du contenu et de chaque champ),
  `Snapshot` et `SnapshotDiff` (ajoutés, modifiés avec leur `ChangeReason`, retirés), écrits et relus sous forme de
  tableaux.
- `EditorOverride` et le port `OverrideStore` : des champs remplacés et des événements masqués, appliqués à chaque
  lecture, une modification d'un champ remplacé signalée.
- `CalendarImporter`, `ImportOutcome`, `Change` et `ImportedDraft` : une actualisation qui garde le dernier instantané
  quand la source échoue, date l'échec, garde la dernière version d'un événement refusé cette fois, et donne des
  brouillons marqués de leur source, de leur clé et de leur UID ; `refreshDue()` avec `RefreshPolicy` (intervalle,
  nouvelles tentatives doublées, plus longue nouvelle tentative).
- Le port `SourceStateStore` ; rien n'est gardé entre deux requêtes.
- La cible de fuzz `ics-reader`, et le banc d'essai `ICalendarReaderBench`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README : la lecture d'iCalendar, les sources,
  l'actualisation d'une source, les points d'extension, les tests et la référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
