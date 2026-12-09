# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the state of each source | Implement `State\SourceStateStore`: `load(string $sourceId): ?SourceState` and `save(SourceState $state)`. A database table keyed by the source's identifier is enough; `SourceState` is a value of scalars, dates, a `FetchValidators` and a `SourceFailure`, and its `seen` an array of strings by string. |
| Read feeds another way | Implement `Source\FeedFetcher`: give a `Fetched` — `Fetched::body()` with the address that answered, or `Fetched::notModified()` — or throw `SourceUnavailable`. A cache, a test or another protocol is another fetcher. |
| Purify with another policy | Pass `Html\EntryHtml` another `Phil\Markup\HtmlPurifier`, another `Level`, or another `ImagePolicy`: `SanitizerPurifier::defaultPolicies($mediaHosts)` keeps only the images of the hosts given. |
| Space the reads differently | Pass `FeedImporter` a `State\RefreshPolicy` with other delays. |
| Bound what a read brings in | Pass `FeedImporter` other `ImportRules`. |
| Read larger or smaller feeds | Pass `Feed\FeedReader` other `ReaderLimits`, and give the same to `HttpFeedFetcher::create()` so that the client reads as many bytes. |

## Writing drafts to the application's content

The library gives drafts; the application writes them. An adapter reads each `ImportOutcome` and, for each
`EntryDraft` of `added`, creates its content — a message of a space, an article, a link — keyed by the draft's
`sourceId` and `key`, so that a draft is never written twice even if a read is replayed; for each draft of `changed`,
it updates that content, or leaves it when an editor has changed it since. It shows the draft's `link` as the source
of the content, so that readers reach the original and the work stays credited to its author, and its `bodyHtml()`,
already purified, as the body.

A Symfony application runs `refreshDue()` from a scheduled message, one source per message when the sources are many,
and passes the bodies a WebSub hub delivers to `receive()` once it has verified their signature.
