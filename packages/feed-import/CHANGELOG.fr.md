<!-- phil-dev source-sha256=3630f347bac7e74289ddfafaad38daee898c76966635a4a09baebdbbf03d8e1d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/feed-import` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Exige `phil/markup` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Les entités d'un fil écrit en UTF-16 ou en UTF-32 sont refusées aussi : elles échappaient au contrôle, qui cherche
  `<!ENTITY` dans les octets, et une entité de 100 ko nommée 5 000 fois donnait 500 Mo de texte. Un fil en UTF-16 sans
  type de document interne est toujours lu.

## 0.1.1-alpha - 2026-12-22

### Corrigé

- L'intervalle d'une source et le délai que demande son serveur durent le temps prévu autour d'un changement d'heure,
  quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `HttpFeedFetcher::create()` et `FeedLocator::create()` prennent `resolve`, des adresses fixées pour des noms d'hôte,
  que `SafeHttpClient` vérifie toujours contre les réseaux privés.
- `Feed\FeedReader` : RSS 2.0 (et 0.91, 0.92), RSS 1.0 (et 0.90) et Atom 1.0, chaque élément trouvé par son espace de
  noms ; un fil refusé en entier au-delà de ses octets, quand il déclare une entité ou un type de document interne,
  quand il n'est pas bien formé ou n'est pas un fil ; le réseau jamais lu ; titres, auteurs et catégories en texte brut
  sur une ligne, coupés ; résumés et contenus en HTML, constructions de texte Atom échappées ou sérialisées ; adresses
  résolues par rapport à `xml:base` et à l'adresse lue, gardées seulement si elles sont publiques ; dates de RFC 3339,
  du profil W3C d'ISO 8601 et RFC 822 lues en UTC ; entrées au-delà de la borne non lues et fil marqué tronqué ; une
  entrée vide, ou dont le HTML dépasse ses octets, refusée.
- `Feed\ReaderLimits`, `Feed`, `FeedEntry` avec sa `key()` (identifiant, puis lien, puis condensé) et son
  `fingerprint()`, `Enclosure`, `RejectedEntry` et `FeedFormat`.
- `Source\FeedSource`, les adresses `feed://` et `feed:` lues comme l'adresse web qu'elles désignent ;
  `Source\FeedFetcher` et `HttpFeedFetcher`, par `phil/safe-http` : lectures conditionnelles par `ETag` et
  `Last-Modified`, l'adresse qui a répondu comme base, `Retry-After` en secondes transmis avec un `429` ou un `503`,
  échecs qui montrent une adresse par sa seule origine ; `FetchValidators`, `Fetched` et `FailureKind`.
- `Html\EntryHtml` : le HTML d'une entrée analysé par l'analyseur HTML5 de PHP, ses adresses rendues absolues, `srcset`
  retiré, ses images changées en liens, gardées ou retirées selon `ImagePolicy`, puis purifié par le `HtmlPurifier` de
  `phil/markup`, à `forum` par défaut.
- `FeedImporter` : nouvelles entrées jamais importées deux fois, entrées modifiées signalées, entrées qui quittent le fil
  gardées comme vues, doublons comptés une fois, nouvelles entrées données de la plus ancienne à la plus récente ;
  `refresh()`, `refreshDue()` et `receive()` pour un fil qu'un concentrateur WebSub pousse ; `ImportRules` (`maxNew`,
  `maxAgeDays`, `maxSeen`), `ImportOutcome`, `EntryDraft` et `WebSubHint`.
- `State\SourceState`, `SourceFailure`, `SourceStateStore` et `RefreshPolicy` : lectures espacées quand un fil ne change
  pas ou échoue, le `ttl` du fil et le `Retry-After` d'un serveur respectés.
- `Discovery\FeedDiscovery` et `FeedLocator` : les fils qu'une page annonce, ou le fil qu'est une adresse, pour qu'une
  personne choisisse ; `DiscoveredFeed`.
- Les exceptions `UnreadableFeed`, `SourceUnavailable`, `InvalidSource` et `InvalidLimits`, sous
  `Exception\FeedImportException`.
- La cible de fuzz `feed-import-reader` et le banc d'essai `FeedImportBench`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Exige `phil/markup` 0.4, `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et
  aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Une longue base commune ne multiplie plus le travail de résolution de liens courts (audit P-73) : la base analysée
  sert d'une adresse à la suivante, une base plus longue qu'une adresse ne peut l'être (`Url::MAX_LENGTH`) n'est pas
  une base, le lecteur Atom vérifie la relation d'un lien avant de le résoudre, et il s'arrête à `MAX_LIST` liens d'une
  relation et à `MAX_LIST` pièces jointes. `Feed::$hubs` contient désormais au plus `MAX_LIST` concentrateurs.
