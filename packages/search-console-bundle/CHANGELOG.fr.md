<!-- phil-dev source-sha256=7c0a861ad6554da34f4c54f630ee355c19cd7305f0efb795e8c24853e9ffbfba -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/search-console-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Sécurité

- Refuse `phil/reporting-bundle` avant la 0.4.5-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

## 0.1.1-alpha - 2026-12-22

### Corrigé

- Le dernier jour d'une période est juste autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a
  un : l'écart était d'une heure.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `DailyCopy` : copie une propriété pour chacun de ses types de recherche, du jour qui suit le dernier jour définitif
  gardé — ou des `initial_days` de la première copie — jusqu'à hier, le jour de Search Console ; les totaux de chaque
  jour lus groupés par jour seulement, les lignes détaillées par jour et selon les `dimensions` configurées, les plus
  cliquées d'abord, coupées à `max_rows` ; chaque jour remplacé en entier, un jour sans impression gardé avec des zéros,
  les derniers jours gardés provisoires et remplacés à la copie suivante ; `CopyReport` et `TypeCopy` disent ce qu'elle
  a écrit.
- `Properties` : les propriétés de la configuration, chacune avec le client de `phil/search-console` construit avec ses
  propres identifiants — la clé JSON d'un compte de service, avec un sujet délégué au besoin, un jeton d'actualisation,
  ou l'`AccessTokenProviderInterface` de l'application —, construit la première fois qu'on le demande.
- `Domain\Contract\FigureStoreInterface`, avec `DbalFigureStore` sur deux tables (`FigureTables`, ajoutées au schéma
  que génère l'ORM par `FigureSchemaListener`) et `InMemoryFigureStore` ; `forget()` retire tous les chiffres d'une
  propriété.
- `PropertySettings`, `DayFigures`, `Totals` (la position pondérée par les impressions) et `Measure` ; les exceptions
  `InvalidSettings` et `UnknownProperty` sous `SearchConsoleBundleException`.
- Le message `CopySearchConsole` et son gestionnaire, qui fait échouer pour de bon ce qu'un nouvel essai ne réparerait
  pas et laisse Messenger réessayer un quota épuisé ; l'horaire `phil_search_console` de Symfony Scheduler ; la commande
  `phil:search-console:copy`.
- `SearchConsoleMetric` et `SearchConsoleSeries` : les clics, impressions, taux de clics et position moyenne de chaque
  propriété, et ses clics et impressions jour par jour, pour les tableaux de bord de `phil/reporting-bundle`.
- La configuration `store`, `connection`, `http_client`, `clock` et `properties`, chaque propriété avec `site_url`, ses
  identifiants, `search_types`, `dimensions`, `initial_days`, `max_rows`, `schedule` et `widgets`.
- La recette Flex dans `recipe/0.1` : le bundle inscrit et `config/packages/phil_search_console.yaml`, sa propriété
  d'exemple en commentaire.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Exige `phil/safe-http` 0.5, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
