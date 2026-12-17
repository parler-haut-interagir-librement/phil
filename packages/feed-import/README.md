# phil/feed-import

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/feed-import/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/feed-import)

**Follow other sites' RSS and Atom feeds: each new entry a draft with its source and canonical link, its HTML purified,
reads spaced out, WebSub hubs found.**

phil/feed-import is a plain PHP library. It reads RSS 2.0, RSS 1.0 and Atom 1.0 feeds strictly and within bounds,
through `phil/safe-http`, and tells what is new or changed since the last read. Each new entry comes out as a neutral
draft — its source, its key, its canonical link to the original, its title in plain text, its summary and content in
HTML purified by `phil/markup` with every address made absolute — that the application turns into its own content: a
message of a space, an article, a link.

A feed is a window on the latest entries: an entry seen once is never imported twice, an entry that leaves the feed is
not removed, and an entry the feed changes is reported. Reads are conditional (`ETag`, `Last-Modified`), spaced out
when a feed does not change or fails, and held back when a server asks with `Retry-After`. A feed that announces a
WebSub hub says so, and a feed the hub pushes is imported without a request. Feed discovery lists the feeds a page
announces, for a person to choose from. The page behind an entry's link is never fetched: the library imports what
the author published in the feed, and links to the rest.

## Status

| Part | State |
|---|---|
| `Feed\FeedReader`, `ReaderLimits`, `Feed`, `FeedEntry`, `Enclosure`, `RejectedEntry` | Implemented and tested |
| `Source\FeedSource`, `FeedFetcher`, `HttpFeedFetcher`, `FetchValidators`, `Fetched` | Implemented and tested |
| `Html\EntryHtml`, `ImagePolicy` | Implemented and tested |
| `FeedImporter`, `ImportRules`, `ImportOutcome`, `EntryDraft`, `WebSubHint` | Implemented and tested |
| `State\SourceState`, `SourceStateStore`, `RefreshPolicy` | Implemented and tested |
| `Discovery\FeedDiscovery`, `FeedLocator`, `DiscoveredFeed` | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Reading feeds](doc/reading.md) | What the reader accepts and refuses, what it takes from each entry, its bounds. |
| [Importing](doc/importing.md) | Sources, conditional reads, new and changed entries, the rules, the HTML, failures and the refresh policy, WebSub. |
| [Discovery](doc/discovery.md) | Finding the feeds behind an address a person gives. |
| [Extension points](doc/extension-points.md) | The ports, and the adapter that writes drafts to the application's content. |
| [Testing](doc/testing.md) | The package's tests, its fuzz target and its benchmark. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/feed-import
```

```php
use Phil\FeedImport\FeedImporter;
use Phil\FeedImport\Html\EntryHtml;
use Phil\FeedImport\Source\FeedSource;
use Phil\FeedImport\Source\HttpFeedFetcher;
use Phil\Markup\Adapter\SanitizerPurifier;
use Symfony\Component\Clock\NativeClock;

$importer = new FeedImporter(HttpFeedFetcher::create(), $stateStore, new EntryHtml(SanitizerPurifier::defaultPolicies()), new NativeClock());
$outcome = $importer->refresh(FeedSource::of('space-42-news', 'https://news.example.org/feed.xml'));

foreach ($outcome->added as $draft) {
    // $draft->link: the original; $draft->title; $draft->bodyHtml(): purified HTML
}
```

`$stateStore` implements the library's storage port, `State\SourceStateStore`; the library itself keeps nothing
between two requests.

## Requirements

PHP 8.5 or later, with `dom`, `libxml` and `mbstring`; `phil/markup`, `phil/safe-http` and `phil/url`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
