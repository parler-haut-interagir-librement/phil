# The downloads

```php
use Phil\PodcastBundle\Application\Downloads;

$downloads->totals([$episode->id]);                                     // ['0197…' => 1204]
$downloads->daily($episode->id, new DateTimeImmutable('-30 days'), new DateTimeImmutable()); // ['2027-04-10' => 87, …]
```

The count follows the manner of the podcast measurement guidelines of the IAB; it is neither certified nor the same in
every point:

- A listener — an address and a user agent — counts **once per episode and day**. A day is a UTC day, where the
  guidelines take any 24 hours: who listens before and after midnight counts twice.
- A request for less than **a minute** of audio does not count. Several short requests are not added together, and what
  was asked for counts, whether or not it was all received.
- A robot that says it is one does not count, nor does a request without a user agent.
- People behind one address with the same application count as one.

## What another host counted

A podcast that comes from another host brings its count along, day by day or as one total on one day, such as that of the
publication:

```php
$downloads->carryOver($episode, new DateTimeImmutable('2021-04-10'), 1204);
```

The number is kept beside what is counted here, and `totals()` and `daily()` add both. Given again for the same day, a
number replaces the one before, so that a migration run twice doubles nothing; `0` takes it away. Two different days add
up.

## What is kept

No address is kept. A digest of the address and the user agent stands for the listener until the end of the day, made by
`phil/ip-anonymizer` with a random salt that the cache forgets when the day ends: after that, nobody can tell whose it
was, nor link two days. `phil:podcast:purge` then deletes the digests; the numbers stay.

- The pool of `downloads.cache` is shared by every server, and is neither saved nor backed up. The default `cache.app`
  is a directory of the server, where the salt of the last day counted stays until the next one replaces it: run the
  purge every day. With several servers, name a pool in Redis or Memcached; two that begin a day at the same instant may
  count its first listeners twice.
- A cache emptied during the day draws another salt, and the listeners of the day may count again.
- Behind a proxy, set `framework.trusted_proxies`: without it, everybody has the address of the proxy.

A failure of the count is logged and never stops a listener. Set `downloads.enabled` to `false` to count nothing.
