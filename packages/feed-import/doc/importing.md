# Importing

`FeedImporter` reads a source again and gives the drafts of what is new or changed since its last read. It keeps
nothing itself: the state of each source is behind `State\SourceStateStore`, so that one importer serves every request
of a worker alike.

```php
$importer = new FeedImporter($fetcher, $states, $html, $clock, $reader, $policy, $rules);
$outcome = $importer->refresh($source);       // one source, now
$outcomes = $importer->refreshDue($sources);  // the sources the refresh policy says are due
$outcome = $importer->receive($source, $body); // a feed a WebSub hub pushed
```

## Sources

`Source\FeedSource::of(string $id, Url|string $url)` names a feed: its identifier, under which its state is kept — 1 to
255 bytes, no control character —, and its address, a public `http` or `https` address as `phil/url` reads it.
`feed://…` is read as `https://…`, and `feed:https://…` as the address it wraps. Anything else throws
`Exception\InvalidSource`, whose message shows the address by its origin alone.

## Fetching

`Source\HttpFeedFetcher` reads the feed through `phil/safe-http`: no private network, every redirect checked, the time
and the bytes bounded. `HttpFeedFetcher::create()` gives it its own client: 10 seconds to connect and wait, 30 for the
whole read, the reader's bytes, 3 redirects, the user agent `PhilFeedImport/0.1`. Its `resolve` fixes the address of
a host name, as curl's `--resolve` does; that address is still checked against the private networks.

- The read is **conditional**: the `ETag` and `Last-Modified` of the last answer are sent back as `If-None-Match` and
  `If-Modified-Since`, and a `304 Not Modified` changes nothing but the dates of the state. A validator that is empty,
  longer than 1,024 bytes or holds a control character is not kept.
- The address that answered, after the redirects, is the base of the feed's relative addresses.
- A failure throws `Exception\SourceUnavailable`, of a `Source\FailureKind`: `Unreachable`, `Status` (with the status),
  `Refused` (a private network or too many redirects), `TooLarge`, `Invalid`. Its message shows the address by its
  origin alone, `/…` standing for the rest, since a private feed keeps its token in its path or its query.
- A `429` or a `503` with a `Retry-After` in seconds passes that delay on, as `retryAfter`; a `Retry-After` given as a
  date is not read.

## New and changed entries

A feed is a window on its latest entries, not a whole:

- an entry is **new** when its key was never seen for the source; **changed** when it was, with another fingerprint
  (see [Reading feeds](reading.md#what-an-entry-gives));
- an entry that leaves the feed is not removed, and one seen before is never imported twice;
- an entry given twice in the same feed counts once, the first;
- `ImportOutcome::$added` holds the new entries **oldest first**, so that a space reads in order: the newest first,
  those without a date after them, the newest kept, then the list reversed; `ImportOutcome::$changed` holds the
  changed ones in the order of the feed.

The keys seen are kept in the state with their fingerprints, those of the last read first, `ImportRules::$maxSeen` at
most.

## The rules

`ImportRules` bounds what one read brings in, so that a feed followed for the first time, or one that republishes its
archive, does not flood a space:

| Rule | Default | Range |
|---|---|---|
| `maxNew` — the newest new entries kept; the others are marked seen and counted in `ImportOutcome::$skipped` | 50 | 1 to 1,000 |
| `maxAgeDays` — a new entry dated further back is marked seen and skipped; an entry without a date is kept | none | 1 to 36,500 |
| `maxSeen` — the keys remembered per source | 2,000 | 100 to 10,000 |

An entry forgotten past `maxSeen` and still in the feed would come back as new: the bound stays well above the length
of a feed.

## The HTML of a draft

`Html\EntryHtml` makes the summary and the content of each draft safe to show, keeping where its links and images lead:

1. the fragment is parsed as a browser parses it, by PHP's HTML5 parser;
2. every `href` and `src` is made absolute against the entry's base — a relative address would otherwise lead into the
   application's own site —, and one that cannot be resolved is removed; `srcset` is removed;
3. the images follow the `Html\ImagePolicy`: `Link`, the default, turns each image into a link to its address, its
   text the image's `alt` or the address — no reader's browser calls the other site until the reader follows the
   link; `Keep` keeps them, the purifier still deciding which hosts an image may come from; `Drop` removes them, their
   `alt` kept as text;
4. the result passes through the `HtmlPurifier` of `phil/markup` at its level, `forum` by default: paragraphs, links,
   lists, quotes, code and images, nothing that runs, loads a frame or submits.

An HTML that comes out empty is null. `EntryDraft::bodyHtml()` gives the content, or the summary when the feed gives
only that. An entry whose HTML the purifier refuses as too large is left out as a `RejectedEntry` of reason
`too-large`, and still marked seen.

## Failures and the refresh policy

A source that fails keeps the entries it had seen. Its state records the `State\SourceFailure` — kind, message, date,
status —, the failures in a row, and the moment before which the source asked not to be read, from `retryAfter`, held
to seven days. A feed the reader refuses is a failure of kind `Invalid`, or `TooLarge` past its bytes.

`State\RefreshPolicy` says when `refreshDue()` reads a source again, since an importer reads other people's servers:

| Case | Delay after the last check |
|---|---|
| never checked | due now |
| working | `interval` (1 hour), or the feed's `ttl` when longer, up to seven days; doubled for each read in a row that found nothing new — a `304` counts —, up to `idle` (1 day) |
| failing | `retry` (5 minutes), doubled for each failure in a row past the first, up to `backoff` (1 day) |
| asked to wait | not before the moment of its `Retry-After` |

Every delay is between 60 seconds and seven days; `idle` is at least `interval`, and `backoff` at least `retry`. A read
that finds an entry new or changed brings the interval back.

## WebSub

A feed that announces a WebSub hub and its own address gives `ImportOutcome::$webSub`, a `WebSubHint` with the `hub`
and the `topic`. The application subscribes, verifies the hub's requests and the signature of each delivery, then
passes the body to `FeedImporter::receive()`, which imports it as a read, without a request, keeping the validators of
the last read. A body that is not a feed throws `Exception\UnreadableFeed`, for the application to answer with an
error; nothing is recorded as a failure.

## What the importer never does

- It never fetches the page behind an entry's link, nor any image or enclosure: it imports what the author published
  in the feed, and links to the rest, so that the work stays credited to its author.
- It never stores anything itself, nor sends anything to the sites it reads but its requests.
