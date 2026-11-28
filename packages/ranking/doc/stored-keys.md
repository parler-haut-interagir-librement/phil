# Stored keys

`rank()` sorts in memory, up to the policy's `maxEntries`. A long list — every thread of a forum — is better sorted by
the database, on keys the application stores beside each entry.

## A key per sort, in a column

`Ranker::key()` depends only on the entry, the policy and the instant given as now. The application computes the keys it
offers, stores them in float columns with an index, and orders by them:

```php
$item->hotKey = $ranker->key(Sort::Hot, $entry, $now);
$item->bestKey = $ranker->key(Sort::Best, $entry, $now);
$item->refreshUntil = $ranker->refreshUntil($entry);
$item->refreshedAt = $now;
```

```sql
SELECT id FROM thread WHERE community_id = :community ORDER BY hot_key DESC, published_at DESC, id ASC LIMIT 25
```

The same tie-breakers as `rank()` — publication, then identifier — keep the database's order and the library's alike.

Controversial, Top, Best, New and New Comments do not depend on time: their keys change only when the entry does — a
vote, a comment. Recompute them when that happens.

## Periods in SQL

`Period::since($now)` gives the earliest publication a period keeps, or `null` for `All`:

```php
$since = Period::Week->since($now);   // WHERE published_at >= :since
```

## The batch refresh

Hot, Active and Scaled fall with time (`Sort::decays()`), so their stored keys age. A scheduled task recomputes them, but
only for the entries that need it: a decaying key is 0 from the horizon on, a week after publication or after the
latest bump by default, and stays 0 until a new bump.

`Ranker::refreshUntil($entry)` gives that instant, and `needsRefresh($entry, $refreshedAt)` says whether a key stored at
`$refreshedAt` was computed before it. Stored beside the keys, the instant narrows the task to a query:

```sql
SELECT id FROM thread WHERE refreshed_at < refresh_until
```

A vote or a comment recomputes the keys of its entry at once, and a comment may move its `refresh_until` later. How
often the task runs sets how fresh the order is: every few minutes is plenty for a half-life of twelve hours.
