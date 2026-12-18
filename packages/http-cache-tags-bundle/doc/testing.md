# Testing

| Area | What is covered |
|---|---|
| `CacheTag`, `ResponseTags`, `Invalidator` | Every check; once each; purged once; no purger |
| `ResponseTagsListener`, `#[CacheTag]`, `cache_tag()`, `InvalidationFlushListener` | Route parameters, missing ones, the header, sub-requests, the end of a request |
| `VarnishPurger`, `CloudflarePurger`, `InvalidateOnFlushListener` | The requests sent, chunks of a hundred, the status bounds; a flush's entities |
| The lifetime and the `Vary` of a page | The shortest of the fragments, a private fragment, the next change, a moment past, a response without a date or fresh by its `Expires`, a lifetime that is no number; the `Vary` of the fragments, once each |
| `ContextFingerprint`, `ContextCookieListener` | Defaults without a cookie, the key, the order, an undeclared value, the bound; the cookie set, kept, cleared, the response made private |
| `PurgeScheduledCommand` | The window and its bounds, the entities of every schedule, no clock |
| `PhilHttpCacheTagsBundle` | Services, headers, purgers, the context cookie, refused settings |

A functional suite boots a kernel with FrameworkBundle, DoctrineBundle on SQLite, TwigBundle and the bundle purging a
Varnish that writes down what it is asked, with sessions and a listener that tags late: `HttpCacheTagsBundleTest`
renders a tagged page, the late tag included, and purges it when a flush renames it, once the request ends. Behind
Symfony's `HttpCache`, a catalogue in French or English with a fragment that reads `Sec-GPC` is kept once per language
and per answer, a request that names no language included, for the lifetime of its fragment. A visitor in another
currency gets the fingerprint and a private page; a page published by schedule within the window is purged.

```sh
vendor/bin/phpunit packages/http-cache-tags-bundle/tests
```

## Benchmarks

The phpbench benchmarks in `tests/Benchmark` measure the hot paths at several sizes. From the root of the monorepo:

```sh
composer bench -- packages/http-cache-tags-bundle/tests/Benchmark
```
