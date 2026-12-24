# Purge

A measure or a keyword filter that ends — muted for a week, a filter of a day — stops being read at the moment it ends:
the library compares that moment with the clock on every question, so nothing waits for the purge to take effect. Its
row stays until the purge gives it back. Until then it counts toward the 10,000 measures of its owner, and the export
of their data still lists it.

The purge deletes every measure and filter whose end is at that moment or before, in one transaction of two
`DELETE` statements on the `ends_at` indexes, and says how many it removed. It sends no event: the end of a measure
is not news to anyone.

## By schedule

```yaml
phil_user_blocks:
    purge:
        schedule:
            enabled: true
            every: '1 day'
            time: '04:00'    # UTC
```

The schedule `phil_user_blocks` of symfony/scheduler sends a `PurgeExpiredRestrictions` message every period from that
time; run its transport in a worker:

```sh
php bin/console messenger:consume scheduler_phil_user_blocks
```

The message carries nothing. Its handler, `PurgeExpiredRestrictionsHandler`, calls `UserBlocks::purgeExpired()`.

## By command

```sh
php bin/console phil:user-blocks:purge
```

It purges once and prints how many measures and filters it removed: for a cron job when Symfony Scheduler is not
used, or after an import.

## By message

Dispatch `Phil\UserBlocksBundle\Application\Message\PurgeExpiredRestrictions` on your own bus, or call
`UserBlocks::purgeExpired()` from your code.
