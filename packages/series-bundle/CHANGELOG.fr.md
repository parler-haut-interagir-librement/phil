<!-- phil-dev source-sha256=e1906f38ed61f8730a946d3f8c3f7e335953fcb7c32bedc63df9d1beda2c080f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/series-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

## 0.3.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.2](doc/fr/installation.md#mise-à-niveau-depuis-02). Sur PostgreSQL, il n'y
a rien à exécuter.

### Modifié

- Les dépendances de développement acceptent `phil/follow-bundle` 0.3, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.2.5.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes.
  L'ORM l'installe déjà.
- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/series.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.

### Sécurité

- Sur MySQL et MariaDB, `ann` n'a plus la progression d'`Ann`, et effacer l'une n'efface plus les lectures et les débuts
  de l'autre ; l'article `a` ne passe plus pour l'article `A` : ces colonnes ne fixaient aucune collation, si bien
  qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Ce qui est à un membre n'est jamais lu ni enlevé sous un identifiant qui ne diffère que par des espaces finales, que
  `utf8mb4_bin` ignore : enregistrer une lecture ou un début pour le second des deux lève la
  `UniqueConstraintViolationException` de Doctrine quand le premier l'a.

## 0.2.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- Les gabarits Twig `@PhilSeries/series.html.twig` et `navigation.html.twig`, avec leur propre mise en page et leurs
  messages en anglais et en français dans le domaine `phil_series` : la table des matières par saison, avec l'état de
  chaque entrée pour le lecteur, une barre de progression, la prochaine entrée à lire et la date où une entrée
  verrouillée ouvre ; les liens précédente et suivante avec la place de l'entrée dans sa série. L'application donne
  l'adresse de chaque entrée et met ses formulaires dans le bloc `series_actions`.
- `NotifySeriesFollowers` : avec phil/follow-bundle enregistré, une activité `entry.added` publiée sur la série à chaque
  `EntryAdded`, sous l'identifiant de l'entrée, pour que follow-bundle avise chaque abonné une fois ; options
  `followers.enabled` et `followers.subject_type` (`phil_series.series`).
- `SeriesPrivacy` : avec phil/privacy-bundle installé, le module `series` d'une demande d'accès ou d'effacement, les
  débuts et les lectures du membre exportés, puis retirés.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- Des séries de cibles que l'application nomme par un type et un identifiant, jamais lues par le bundle ; la dépendance
  du squelette à phil/content-bundle est retirée. `target_types` borne les types mis en série.
- Une cible une fois par série, dans autant de séries que voulu, chacune avec sa place ; le titre d'une entrée gardé
  pour la table des matières.
- L'ordre dit par avant et après, jamais par un numéro : des places de 1 sans trou, renumérotées à chaque déplacement et
  retrait ; 10 000 entrées par série au plus.
- Des saisons facultatives : une série n'en a aucune, ou chaque entrée est dans l'une d'elles ; la première saison prend
  les entrées déjà là, seule une saison vide se retire, 100 saisons au plus.
- Le statut d'une série, en cours, en pause ou terminée, et son rythme, une durée ISO 8601 d'une heure à 366 jours,
  d'où la date de la prochaine entrée attendue.
- La table des matières, avec le numéro d'une entrée dans sa saison, précédent et suivant, et les séries d'une cible.
- Les lectures d'un membre, une par cible, comptées dans chaque série qui la tient et refusées pour une cible d'aucune
  série ; l'état de chaque entrée — lue, ouverte, verrouillée —, la prochaine à lire et la part lue, arrondie vers le
  bas.
- Trois façons d'ouvrir les entrées, en plus de la date de chaque entrée : `Open`, `Sequential` après la lecture de la
  précédente, et `Drip`, n − 1 intervalles après le début du membre ; des intervalles d'une heure à 366 jours, ajoutés
  au calendrier.
- `SeriesFinished` quand un membre lit la dernière entrée d'une série qu'il n'avait pas lue.
- Les données structurées de schema.org : `CreativeWorkSeries` avec `hasPart` et l'`isPartOf` d'une entrée, à partir
  d'adresses données en `Uri\WhatWg\Url`.
- L'export des débuts et des lectures d'un membre, et leur effacement en une transaction.
- Des événements PSR-14 qui ne portent que des identifiants : `EntryAdded`, `SeriesStatusChanged`, `SeriesFinished`.
- `DoctrineSeriesRepository`, associé par attributs sur cinq tables, dont les transactions sont annulées par la
  connexion pour qu'un refus laisse le gestionnaire d'entités ouvert, et `InMemorySeriesRepository`, sous un même
  contrat de tests.
- La configuration `phil_series`, la documentation dans `doc/` et un banc d'essai.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Instants gardés en UTC : chaque colonne de date est associée au type `datetime_utc_immutable` et les requêtes qui
  comparent des instants passent le même type, quel que soit le fuseau du processus PHP.
