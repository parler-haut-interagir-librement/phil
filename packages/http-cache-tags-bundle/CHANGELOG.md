# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/http-cache-tags-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- `ResponseTags::lifetimes()`, `neverStore()`, and the two shortest lifetimes.
- `PurgeCursor`, where the scheduled purge keeps its last successful run, in `cache.app` by default.

### Changed

- The documentation says that a soft purge may still show withdrawn content for a while.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- `phil:http-cache-tags:purge-scheduled` starts again from its last successful run: a withdrawal that fell while it was
  stopped is purged, up to a day back. It warns when no `ScheduledChanges` service is found.

### Security

- A fragment marked `no-store`, or `private` without a lifetime, no longer leaves the page in a shared cache. The page
  becomes `no-store, private`, or `private`. Clear the HTTP cache once when upgrading.
- The lifetimes of a fragment are read apart for browsers and shared caches, a private fragment's included, less its
  `Age`. A page may be kept for a shorter time than before.

## 0.2.1-alpha - 2026-12-22

### Fixed

- The window of the scheduled purge lasts the time set around a change of time, when the clock runs in a timezone that
  has one: it was an hour off.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Security

- A fragment's lifetime reaches the page: the main response's `s-maxage` and `max-age` are lowered to the shortest
  lifetime its fragments give — `cache_max_age()`, `ResponseTags::maxAge()`, or a fragment rendered inline with its
  own `Cache-Control` —, so that a block fresh for a minute no longer stays ten in a page; a `private` fragment with
  a lifetime makes the page `private`. See [Lifetime and variants](doc/variants.md).
- The `Vary` of the fragments reaches the page: `cache_vary()`, `ResponseTags::varyBy()` or a fragment's own `Vary`
  add `Accept-Language`, `Cookie` or `Sec-GPC` to the main response, each once, so that a shared cache no longer
  serves one visitor's language or consent answer to another. The cost of each in a shared cache, and keeping a
  consent banner out of the shared page, are documented.
- A response that sets or clears the context cookie, or that is rendered in a context value nobody declared, is made
  `private`: a shared cache never keeps the `Set-Cookie`, nor a variant no one bounded.
- The context cookie a client sends back is compared with the fingerprint by `hash_equals()`, in constant time, so
  that the time of the answer tells nothing of the HMAC; a cookie that is no string is not the fingerprint.

### Added

- `cache_changes_at()` and `ResponseTags::changesAt()`: a page expires when its content is published or withdrawn by
  schedule; a moment already past shortens nothing.
- `ScheduledChanges`, autoconfigured with the tag `phil_http_cache_tags.schedule`, and
  `phil:http-cache-tags:purge-scheduled`: the entities published or withdrawn within the window, five minutes by
  default, are passed to the resolvers and their tags purged; run every minute. It needs `symfony/console` and a
  PSR-20 clock. See [Purging](doc/purging.md#when-a-publication-or-a-withdrawal-was-scheduled).
- `CacheContext`, autoconfigured with the tag `phil_http_cache_tags.context`, `ContextFingerprint` and
  `ContextCookieListener`: the values of the contexts — a currency, a tax display — are folded into an HMAC under a
  key derived from the kernel secret, kept in the `phil_cache_context` cookie the cache in front adds to its key, so
  that visitors in the same context share one page; `context.cookie` and `context.max_variants`, 32 by default, bound
  the variants.

### Changed

- `symfony/http-foundation` is required: the listeners read and write the response's `Cache-Control`, `Vary` and
  cookies.

## 0.1.2-alpha - 2026-12-16

### Security

- Requires `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`.

## 0.1.1-alpha - 2026-11-25

### Added

- `http.client`, `http.timeout` and `http.max_duration`: the HTTP client of the purgers, `http_client` by default, and
  how long a purge call may take, 5 and 10 seconds by default; `TIMEOUT` and `MAX_DURATION` of `VarnishPurger` and
  `CloudflarePurger`, and their last two arguments, optional.

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, …).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Security

- `VarnishPurger` and `CloudflarePurger` called without a timeout: a slow cache held a worker until
  `default_socket_timeout`, 60 seconds. Every call waits 5 seconds at most for a byte and lasts 10 at most by default.

## 0.1.0-alpha - 2026-11-11

### Added

- `CacheTag` (value), with `tryOf()`, and `InvalidCacheTag`.
- `ResponseTags`, `Invalidator`, `CacheTagPurger` and `CacheTagResolver`.
- `VarnishPurger` and `CloudflarePurger`, which purge every cache and every chunk before throwing one `PurgeFailed`
  that names each failure, transport errors included.
- `PhilHttpCacheTagsBundle`, extension alias `phil_http_cache_tags`, keys `header`, `purger`, `varnish`,
  `cloudflare` and `invalidate_entities`.
- The `#[CacheTag]` attribute; `ResponseTagsListener`, which leaves out a tag whose route value makes it no tag.
- `InvalidateOnFlushListener`; `InvalidationFlushListener`, which purges at the end of a request, a command or a
  Messenger worker's message, and logs a refused purge with the container's `logger`.
- `CacheTagExtension`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
