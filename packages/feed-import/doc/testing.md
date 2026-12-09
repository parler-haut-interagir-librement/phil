# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a database:

- the reader on feeds written by hand after the specifications, under `tests/Fixtures` and inline: RSS 2.0, RSS 1.0,
  RSS 0.90 and Atom, `xml:base`, text constructs of every type, dates of every form, every refusal and every bound;
- the HTML of the entries through the real purifier of `phil/markup`: addresses made absolute, the three image
  policies, what runs removed;
- the fetcher and the locator through Symfony's `MockHttpClient`, with the hosts pinned to public addresses: `200`,
  `304`, `404`, `429` and `503` with `Retry-After`, an answer too large, a redirect, a private network, a host that does
  not answer; the tests of the clients `create()` builds resolve `example.org`, as `NoPrivateNetworkHttpClient` does,
  and need a name server;
- new, changed and skipped entries, the rules, failures, the refresh policy and WebSub deliveries through
  `FeedImporter`, with the in-memory store and the queued fetcher of `tests/Double`, which an application's tests may
  copy.

In the monorepo, Infection holds the package at 100 % of covered mutants.

## Fuzzing

The fuzz target `feed-import-reader`, `tests/Fuzz/feed-import-reader.php`, reads texts nobody wrote: whatever the
text, the reader gives entries within the bound, each with a key of 255 bytes at most, HTML within its bound and a link
that is a web address, or throws `UnreadableFeed`; never another exception, never a warning. In the monorepo:

```sh
composer fuzz -- feed-import-reader
```

Its seeds are in `tests/Fuzz/corpus/feed-import-reader`: an RSS 2.0, an RSS 1.0 and an Atom feed.

## Benchmark

`tests/Benchmark/FeedImportBench.php` reads a feed of 200 entries, each with a paragraph of links and an image, as each
scheduled refresh does, then purifies the HTML of every entry, as the first read of a feed does: the time must stay in
proportion to the size of the feed.
