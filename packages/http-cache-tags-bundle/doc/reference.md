# Reference

| Type | Kind | Role |
|---|---|---|
| `PhilHttpCacheTagsBundle` | `final class`, `AbstractBundle` | Alias `phil_http_cache_tags`; `RESOLVER_TAG`, `CONTEXT_TAG`, `SCHEDULE_TAG` |
| `Domain\ValueObject\CacheTag` | `final readonly class` | One tag |
| `Domain\Exception\InvalidCacheTag` | exception | A tag that cannot be |
| `Domain\Exception\InvalidVaryHeader` | exception | A header name a response cannot vary by |
| `Domain\Exception\UndeclaredContextValue` | exception | A context value its context did not declare |
| `Application\ResponseTags` | service | The tags, the shortest lifetimes in a browser and in a shared cache, the next changes and the `Vary` of the response being rendered |
| `Application\ContextFingerprint` | service | The fingerprint of the visitor's contexts |
| `Application\CacheContext`, `ScheduledChanges` | interfaces | A context of a cached page; the scheduled changes |
| `Application\Contract\PurgeCursor` | interface | Where the purge of the scheduled changes stopped |
| `Application\Invalidator` | service | The tags to purge, purged once |
| `Application\CacheTagPurger`, `CacheTagResolver` | interfaces | A cache to purge; the tags of an entity |
| `Infrastructure\Http\CacheTag` | attribute | A controller's tags |
| `Infrastructure\Http\ResponseTagsListener` | listener | The attribute's tags; the header, the lifetime and the `Vary` of the main response |
| `Infrastructure\Http\ContextCookieListener` | listener | The cookie of the context fingerprint |
| `Infrastructure\Console\PurgeScheduledCommand` | command | `phil:http-cache-tags:purge-scheduled` |
| `Infrastructure\Cache\CachePurgeCursor` | service | The `PurgeCursor` in `cache.app` |
| `Infrastructure\Http\InvalidationFlushListener` | listener | The purge at the end of a request or a command |
| `Infrastructure\Doctrine\InvalidateOnFlushListener` | Doctrine listener | A flush's entities invalidated |
| `Infrastructure\Purger\VarnishPurger`, `CloudflarePurger`, `PurgeFailed` | purgers | Varnish xkey; Cloudflare's API |
| `Infrastructure\Twig\CacheTagExtension` | Twig extension | `cache_tag()`, `cache_max_age()`, `cache_changes_at()`, `cache_vary()` |
