# Purging

`Invalidator::invalidate('menu')` gathers tags to purge; they are purged once, each tag once, at the end of:

| Where | When |
|---|---|
| A request | `kernel.terminate`, once the response is sent |
| A command | `console.terminate` |
| A Messenger worker's message | `WorkerMessageHandledEvent` or `WorkerMessageFailedEvent`: a page an asynchronous job changes, a publication `phil/scheduled-transitions-bundle` runs from Symfony Scheduler, is purged as soon as the message is done, not when the worker stops |

## When an entity changes

A `CacheTagResolver` names the tags of the responses that show an entity; with autoconfiguration, the bundle finds
it. With `invalidate_entities`, every entity a Doctrine flush inserts, updates or deletes is passed to the resolvers.

```php
final class PageTags implements CacheTagResolver
{
    public function tagsFor(object $entity): iterable
    {
        return $entity instanceof Page ? ['page:'.$entity->id, 'page-list'] : [];
    }
}
```

`Invalidator::invalidateEntity($entity)` does the same for an object that is not flushed.

## When a publication or a withdrawal was scheduled

A page published at nine, or withdrawn at midnight, changes with no flush: nothing purges the list that now shows it,
or still shows it. A `ScheduledChanges` service gives the entities whose publication or withdrawal fell within a
window; with autoconfiguration, the bundle finds it. `phil:http-cache-tags:purge-scheduled` asks every one of them for
the last five minutes, passes each entity to the resolvers, and purges their tags.

```php
final readonly class ScheduledPages implements ScheduledChanges
{
    public function changedBetween(DateTimeImmutable $since, DateTimeImmutable $until): iterable
    {
        return $this->pages->publishedOrWithdrawnBetween($since, $until);   // after $since, up to $until included
    }
}
```

Run the command every minute, from Symfony Scheduler or cron. The window, `--window=300` seconds by default, 60 to
86,400, is longer than the time between two runs on purpose: a late run then misses nothing, and a tag purged twice
costs one more call. After a stop, the window goes back to the last run whose purge the cache accepted, up to a day:
that moment is kept in `cache.app`, by the `PurgeCursor`. After a stop of more than a day, which the command reports,
clear the HTTP cache. When `cache.app` was cleared meanwhile, clear the HTTP cache too, or run the command once with
`--window` as long as the stop, 86,400 at most. Without a `ScheduledChanges` service, the command says there is none.

The command reads the time from the container's PSR-20 clock, `symfony/clock`, and needs
`symfony/console`.

```php
#[AsCronTask('* * * * *')]   // on the command's class, with Symfony Scheduler
```

The page that shows the entity itself expires on time without the command when its template says when it changes,
`{{ cache_changes_at(page.unpublishAt) }}`: see [Lifetime and variants](variants.md).

## The caches

| Purger | What it sends |
|---|---|
| `VarnishPurger` | A `PURGE` request to each Varnish, the tags in `xkey-purge`, separated by spaces, for the xkey module |
| `CloudflarePurger` | `POST /zones/{zone}/purge_cache` with `{"tags": […]}`, a hundred tags per call, with the API token |

With `xkey-softpurge`, Varnish may still serve the former page while it fetches the new one, for as long as its grace
lasts. This applies to every tag, a withdrawn or deleted page included. Keep `xkey-purge` when withdrawn content must
disappear at once.

Every Varnish is purged, and every Cloudflare call made, even when one fails. An answer of 400 or more, or a cache
that cannot be reached, is then one `PurgeFailed` that names each failure, the transport error as its previous one:
those responses stay stale until they expire. `InvalidationFlushListener` logs it as an error, on the `http_cache`
channel, with the container's `logger`, so that a response already sent or a worker keeps going; without a logger, it
is thrown.
