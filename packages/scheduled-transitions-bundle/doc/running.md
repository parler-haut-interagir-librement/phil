# Running

## Symfony Scheduler

With `symfony/scheduler`, the bundle declares the schedule `phil_transitions`: a `RunDueTransitions` message every
`frequency`, handled by `Scheduler::runDue($batch)`. A worker consumes it:

```bash
bin/console messenger:consume scheduler_phil_transitions
```

### The state of the schedule

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to `scheduler.schedules.phil_transitions`.
The schedule keeps its last run in the pool `cache.scheduler`, built on `cache.app`, so that a worker that restarts
resumes where the last one stopped, and, when the service `lock.factory` exists, it runs under the lock
`scheduler_phil_transitions`, in one worker at a time. After a stop, the ticks missed meanwhile make one: a tick applies
the due transitions up to its limit, and the next tick goes on.

The application's own options pass over these ones, for instance:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_transitions:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, without a `lock_factory`, drops both the state and the lock. `cache.app` keeps its items on the file
system by default, and `lock.factory` takes the store the application gives the Lock component, such as `LOCK_DSN` in
Symfony's recipe: when the workers of the schedule run on several hosts, give them a pool and a lock store they share,
such as Redis or a database, or each host keeps a state and a lock of its own. A lock only keeps two workers from
sending the same run: a message Messenger delivers again after a failure still reaches the handler a second time.

## Cron

Without a worker, run the command — it prints the applied, the failed and the stale, and fails when a transition
failed or was found stale:

```bash
* * * * * bin/console phil:scheduled-transitions:run --limit=100
```

## Runs that overlap

A run claims each transition before applying it: one `UPDATE` sets `claimed_until`, `claim_for` seconds after the claim
is made — ten minutes by default —, only while the transition is pending, no other run holds it, and its moment is still
the one the run read and has come: a transition moved to a later moment after the run selected it waits for its new
moment, never applied before. A cron run that lasts past the next minute, cron and a worker both configured, or two
workers consuming the schedule, therefore never apply the same transition twice: the second run skips what the first
holds. Set `claim_for` longer than any handler takes; a run that dies holding a transition lets another take it back
once the claim lapses. A failed attempt lets go of its claim at once, and is retried at the next run.

## The cost of a run

Each outcome is written by one `UPDATE`, which also lets go of the claim, and the transition is then detached from
the entity manager: no later flush of the run, the handlers' included, compares or writes it again. A run of a hundred
transitions costs a claim, the handler and one `UPDATE` per transition, whatever their number.

## When a handler breaks the entity manager

A handler whose own flush fails — a constraint violated — closes Doctrine's entity manager. The failed attempt is
still counted, written by the same plain `UPDATE` on the connection, so `max_attempts` gives it up in time; the run
then stops, and the transitions it did not reach wait, unclaimed, for the next run, which has a new entity manager —
the next cron run, or the worker's next message once the container is reset.
