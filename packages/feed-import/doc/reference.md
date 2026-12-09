# Reference

Every public type of the package, with its role. Names are relative to `Phil\FeedImport`. Types marked `@internal` in
the code (`Feed\Dates`, `Feed\Links`) are not part of the API.

## Importing

| Type | Kind | Role |
|---|---|---|
| `FeedImporter` | `final readonly class` | `refresh(FeedSource): ImportOutcome`, `refreshDue(iterable<FeedSource>): list<ImportOutcome>`, `receive(FeedSource, string $body): ImportOutcome`. |
| `ImportOutcome` | `final readonly class` | `state`, `feed`, `added` (oldest first), `changed`, `skipped`, `rejected`, `webSub`; `wasRead()`, `isFailure()`. |
| `EntryDraft` | `final readonly class` | An entry ready to become content: `sourceId`, `key`, `id`, `link`, `title`, `summaryHtml`, `contentHtml`, `authors`, `published`, `updated`, `categories`, `enclosures`; `of()`, `bodyHtml()`. |
| `ImportRules` | `final readonly class` | `maxNew`, `maxAgeDays`, `maxSeen`, with their bounds as constants. |
| `WebSubHint` | `final readonly class` | The `hub` and the `topic` a feed announces. |

## Reading feeds

| Type | Kind | Role |
|---|---|---|
| `Feed\FeedReader` | `final readonly class` | `read(string $xml, ?Url $base = null): Feed`; throws `UnreadableFeed`. Its namespaces, `TITLE_CHARS`, `NAME_CHARS` and `MAX_LIST` are constants. |
| `Feed\ReaderLimits` | `final readonly class` | `bytes`, `entries`, `contentBytes`, with their bounds as constants. |
| `Feed\Feed` | `final readonly class` | `format`, `title`, `link`, `self`, `hubs`, `ttl`, `entries`, `rejected`, `truncated`. |
| `Feed\FeedEntry` | `final readonly class` | An entry as the feed gives it: `position`, `id`, `link`, `title`, `summary`, `content`, `authors`, `published`, `updated`, `categories`, `enclosures`, `base`; `key()`, `fingerprint()`, `date()`. |
| `Feed\Enclosure` | `final readonly class` | `url`, `type`, `length`. |
| `Feed\RejectedEntry` | `final readonly class` | `position` and `reason`, `EMPTY` or `TOO_LARGE`. |
| `Feed\FeedFormat` | `enum` | `Rss2`, `Rss1`, `Atom`. |

## Sources

| Type | Kind | Role |
|---|---|---|
| `Source\FeedSource` | `final readonly class` | `id` and `url`; `of(string $id, Url\|string $url)`. |
| `Source\FeedFetcher` | interface | `fetch(FeedSource $source, ?FetchValidators $validators = null): Fetched`. |
| `Source\HttpFeedFetcher` | `final readonly class` | A feed read through `phil/safe-http`; `create()`, `ACCEPT`. |
| `Source\FetchValidators` | `final readonly class` | `etag` and `lastModified`; `headers()`, `isEmpty()`. |
| `Source\Fetched` | `final readonly class` | `body`, `url`, `validators`; `body()`, `notModified()`, `isNotModified()`. |
| `Source\FailureKind` | `enum` | `Unreachable`, `Status`, `Refused`, `TooLarge`, `Invalid`. |

## State

| Type | Kind | Role |
|---|---|---|
| `State\SourceState` | `final readonly class` | `sourceId`, `seen`, `validators`, `checkedAt`, `succeededAt`, `changedAt`, `unchangedReads`, `ttl`, `failure`, `failures`, `retryAt`; `read()`, `notModified()`, `failed()`, `isFailing()`. |
| `State\SourceStateStore` | interface | `load(string $sourceId): ?SourceState`, `save(SourceState)`. |
| `State\SourceFailure` | `final readonly class` | `kind`, `message`, `at`, `status`. |
| `State\RefreshPolicy` | `final readonly class` | `interval`, `idle`, `retry`, `backoff`; `nextAt()`, `isDue()`. |

## HTML

| Type | Kind | Role |
|---|---|---|
| `Html\EntryHtml` | `final readonly class` | `clean(?string $html, ?string $base): ?string`, on a `Phil\Markup\HtmlPurifier`, a `Level` and an `ImagePolicy`. |
| `Html\ImagePolicy` | `enum` | `Link`, `Keep`, `Drop`. |

## Discovery

| Type | Kind | Role |
|---|---|---|
| `Discovery\FeedLocator` | `final readonly class` | `locate(Url\|string): list<DiscoveredFeed>`; `create()`, `ACCEPT`. |
| `Discovery\FeedDiscovery` | `final class` | `in(string $html, Url $page): list<DiscoveredFeed>`; `MAX_FEEDS`, `TITLE_CHARS`. |
| `Discovery\DiscoveredFeed` | `final readonly class` | `url`, `title`, `format`. |

## Exceptions

| Type | Kind | Role |
|---|---|---|
| `Exception\FeedImportException` | interface | Every exception of the package. |
| `Exception\UnreadableFeed` | `final class` | A text the reader refuses whole; `tooLarge`. |
| `Exception\SourceUnavailable` | `final class` | A source that gave no feed: `kind`, `status`, `retryAfter`. |
| `Exception\InvalidSource` | `final class` | A source identifier or address refused. |
| `Exception\InvalidLimits` | `final class` | A bound, a delay or a rule out of range. |
