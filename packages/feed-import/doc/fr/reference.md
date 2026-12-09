<!-- phil-dev source-sha256=19d2b71d4c1b19049c1895607900fbeae79714bd7e33239b312828888b4b9140 -->
# Référence

Chaque type public du paquet, avec son rôle. Les noms sont relatifs à `Phil\FeedImport`. Les types marqués
`@internal` dans le code (`Feed\Dates`, `Feed\Links`) ne font pas partie de l'API.

## Importer

| Type | Genre | Rôle |
|---|---|---|
| `FeedImporter` | `final readonly class` | `refresh(FeedSource): ImportOutcome`, `refreshDue(iterable<FeedSource>): list<ImportOutcome>`, `receive(FeedSource, string $body): ImportOutcome`. |
| `ImportOutcome` | `final readonly class` | `state`, `feed`, `added` (de la plus ancienne à la plus récente), `changed`, `skipped`, `rejected`, `webSub` ; `wasRead()`, `isFailure()`. |
| `EntryDraft` | `final readonly class` | Une entrée prête à devenir du contenu : `sourceId`, `key`, `id`, `link`, `title`, `summaryHtml`, `contentHtml`, `authors`, `published`, `updated`, `categories`, `enclosures` ; `of()`, `bodyHtml()`. |
| `ImportRules` | `final readonly class` | `maxNew`, `maxAgeDays`, `maxSeen`, avec leurs bornes en constantes. |
| `WebSubHint` | `final readonly class` | Le `hub` et le `topic` qu'un fil annonce. |

## Lire des fils

| Type | Genre | Rôle |
|---|---|---|
| `Feed\FeedReader` | `final readonly class` | `read(string $xml, ?Url $base = null): Feed` ; lance `UnreadableFeed`. Ses espaces de noms, `TITLE_CHARS`, `NAME_CHARS` et `MAX_LIST` sont des constantes. |
| `Feed\ReaderLimits` | `final readonly class` | `bytes`, `entries`, `contentBytes`, avec leurs bornes en constantes. |
| `Feed\Feed` | `final readonly class` | `format`, `title`, `link`, `self`, `hubs`, `ttl`, `entries`, `rejected`, `truncated`. |
| `Feed\FeedEntry` | `final readonly class` | Une entrée telle que le fil la donne : `position`, `id`, `link`, `title`, `summary`, `content`, `authors`, `published`, `updated`, `categories`, `enclosures`, `base` ; `key()`, `fingerprint()`, `date()`. |
| `Feed\Enclosure` | `final readonly class` | `url`, `type`, `length`. |
| `Feed\RejectedEntry` | `final readonly class` | `position` et `reason`, `EMPTY` ou `TOO_LARGE`. |
| `Feed\FeedFormat` | `enum` | `Rss2`, `Rss1`, `Atom`. |

## Sources

| Type | Genre | Rôle |
|---|---|---|
| `Source\FeedSource` | `final readonly class` | `id` et `url` ; `of(string $id, Url\|string $url)`. |
| `Source\FeedFetcher` | interface | `fetch(FeedSource $source, ?FetchValidators $validators = null): Fetched`. |
| `Source\HttpFeedFetcher` | `final readonly class` | Un fil lu par `phil/safe-http` ; `create()`, `ACCEPT`. |
| `Source\FetchValidators` | `final readonly class` | `etag` et `lastModified` ; `headers()`, `isEmpty()`. |
| `Source\Fetched` | `final readonly class` | `body`, `url`, `validators` ; `body()`, `notModified()`, `isNotModified()`. |
| `Source\FailureKind` | `enum` | `Unreachable`, `Status`, `Refused`, `TooLarge`, `Invalid`. |

## État

| Type | Genre | Rôle |
|---|---|---|
| `State\SourceState` | `final readonly class` | `sourceId`, `seen`, `validators`, `checkedAt`, `succeededAt`, `changedAt`, `unchangedReads`, `ttl`, `failure`, `failures`, `retryAt` ; `read()`, `notModified()`, `failed()`, `isFailing()`. |
| `State\SourceStateStore` | interface | `load(string $sourceId): ?SourceState`, `save(SourceState)`. |
| `State\SourceFailure` | `final readonly class` | `kind`, `message`, `at`, `status`. |
| `State\RefreshPolicy` | `final readonly class` | `interval`, `idle`, `retry`, `backoff` ; `nextAt()`, `isDue()`. |

## HTML

| Type | Genre | Rôle |
|---|---|---|
| `Html\EntryHtml` | `final readonly class` | `clean(?string $html, ?string $base): ?string`, sur un `Phil\Markup\HtmlPurifier`, un `Level` et une `ImagePolicy`. |
| `Html\ImagePolicy` | `enum` | `Link`, `Keep`, `Drop`. |

## Découverte

| Type | Genre | Rôle |
|---|---|---|
| `Discovery\FeedLocator` | `final readonly class` | `locate(Url\|string): list<DiscoveredFeed>` ; `create()`, `ACCEPT`. |
| `Discovery\FeedDiscovery` | `final class` | `in(string $html, Url $page): list<DiscoveredFeed>` ; `MAX_FEEDS`, `TITLE_CHARS`. |
| `Discovery\DiscoveredFeed` | `final readonly class` | `url`, `title`, `format`. |

## Exceptions

| Type | Genre | Rôle |
|---|---|---|
| `Exception\FeedImportException` | interface | Toutes les exceptions du paquet. |
| `Exception\UnreadableFeed` | `final class` | Un texte que le lecteur refuse en entier ; `tooLarge`. |
| `Exception\SourceUnavailable` | `final class` | Une source qui n'a donné aucun fil : `kind`, `status`, `retryAfter`. |
| `Exception\InvalidSource` | `final class` | Un identifiant ou une adresse de source refusé. |
| `Exception\InvalidLimits` | `final class` | Une borne, un délai ou une règle hors plage. |
