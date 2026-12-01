# Workers

The relay keeps no state between batches or runs: the store, the relay and the runner are stateless services, and a
long-running process holds nothing from one batch to the next. Each run is bounded: a batch holds at most
`relay.batch_size` records, and a run ends after its batches, its time or a signal.

## Under a process manager

```ini
; supervisord
[program:outbox-relay]
command=php /srv/app/bin/console phil:outbox:relay --time-limit=3600
autorestart=true
```

The run sleeps `--sleep` seconds after a batch that found nothing, and ends after an hour so that the process manager
starts a fresh one. SIGTERM ends it after the batch under way.

## One run at a time

With `relay.lock` and a lock factory — FrameworkBundle's `lock.factory`, present when `symfony/lock` is installed —,
one run at a time holds the lock `phil_outbox.relay`, refreshed after each batch, for twice the lease. A run started
while another holds it gives way at once. Use a store of locks that every host shares when the relay runs on several
hosts.

Without the lock, several runs share the outbox safely: each batch is leased, so that two runs never deliver the same
record while its lease runs, and the records of an ordering key still go one after the other. Turn `relay.lock` off to
relay with several processes at once.

## On a schedule

```yaml
phil_outbox:
    scheduler:
        enabled: true
        frequency: 60
        max_batches: 10
```

The bundle adds a schedule `phil_outbox` of Symfony Scheduler: every `frequency` seconds, a `RelayOutbox` message,
which carries nothing, reaches `RelayOutboxHandler`, which relays until the outbox is empty or `max_batches` batches
are spent. A Messenger worker consumes it:

```sh
php bin/console messenger:consume scheduler_phil_outbox
```

The scheduled trigger needs `symfony/scheduler` and `symfony/messenger`; a tick that finds another run holding the
lock does nothing.

### The state of the schedule

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to `scheduler.schedules.phil_outbox`. The
schedule keeps its last run in the pool `cache.scheduler`, built on `cache.app`, so that a worker that restarts resumes
where the last one stopped, and, when the service `lock.factory` exists, it runs under the lock `scheduler_phil_outbox`,
in one worker at a time. After a stop, the ticks missed meanwhile make one: a tick relays until the outbox is empty or
`max_batches` batches are spent, and the next tick goes on. The schedule's lock and the lock of `relay.lock` are two
locks: the first keeps the ticks to one worker, the second keeps the runs, the command's included, to one at a time.

The application's own options pass over these ones, for instance:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_outbox:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, without a `lock_factory`, drops both the state and the lock. `cache.app` keeps its items on the file
system by default, and `lock.factory` takes the store the application gives the Lock component, such as `LOCK_DSN` in
Symfony's recipe: when the workers of the schedule run on several hosts, give them a pool and a lock store they share,
such as Redis or a database, or each host keeps a state and a lock of its own. A lock only keeps two workers from
sending the same run: a message Messenger delivers again after a failure still reaches the handler a second time.

## The purge

Run `phil:outbox:purge` on a schedule of its own, such as a recurring message of the application's schedule or a
cron entry, to remove the delivered records past their retention.
