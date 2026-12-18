<!-- phil-dev source-sha256=32df7712bd2dfa3dea1ab12730e58990a891ccdda2813fe0c19643944f0b21db -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/search-console` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `SearchConsoleClient`, un lecteur de l'API de Search Console par phil/safe-http : `sites()` liste les propriétés du
  compte avec leur `PermissionLevel` ; `searchAnalytics()` lit une page d'un rapport ; `rows()` lit page après page
  jusqu'à `$maxRows`, 50 000 par défaut ; `sitemaps()` liste les plans de site d'une propriété ou d'un index ;
  `inspect()` lit ce que l'index sait d'une adresse de la propriété.
- `Property` : une propriété de domaine ou un préfixe d'adresse, lu par phil/url, et `covers()` pour les adresses sous
  elle.
- `SearchAnalyticsQuery`, `DateRange`, `Filter` et les énumérations `Dimension`, `SearchType`, `FilterOperator`,
  `Aggregation` et `DataState` : des requêtes vérifiées avant leur envoi — chaque dimension une fois, 20 filtres, aucun
  filtre sur la date ni l'heure, l'heure seulement à l'heure, de 1 à 25 000 lignes — et des jours comptés à l'heure de
  la côte du Pacifique.
- `SearchAnalyticsReport` et `Row` : des clés par dimension gardées telles que Google les donne, et les lignes des
  jours ou des heures que Google n'a pas fermés marquées provisoires.
- `Sitemap`, `SitemapContent`, `UrlInspection` et `CrawlBlock` : les états d'un plan de site, l'état d'indexation d'une
  adresse, et la règle qui tient une page à l'écart — robots.txt, une balise meta ou un en-tête — expliquée.
- `GoogleTokens` avec `ServiceAccount` (une assertion RS256, RFC 7523, `webmasters.readonly` seulement, délégation à
  l'échelle du domaine) ou `RefreshToken`, des jetons gardés jusqu'à une minute avant leur expiration, lue à l'horloge PSR-20 reçue ;
  `StaticAccessToken` ; une clé dont le `token_uri` n'est pas celui de Google refusée ; clés, secrets et jetons jamais
  montrés ni sérialisés.
- Les exceptions `InvalidQuery`, `InvalidCredentials`, `TokenRefused`, `RequestFailed`, `Unreachable` et
  `UnreadableAnswer`, toutes des `SearchConsoleException`.
- La cible de fuzz `search-console-answers`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
