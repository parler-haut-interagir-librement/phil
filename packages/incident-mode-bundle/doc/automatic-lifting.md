# Automatic lifting

An incident ends at its end whether or not anything runs: past its end, it suspends nothing, and every checkpoint lets
the request through. The lifting **records** that end in the journal — lifted at its end, without an actor — and sends
the library's `IncidentLifted`, once.

## The delayed message

With Messenger installed and the bus of `lifting.bus` registered, each started or extended incident sends the
library's `Phil\IncidentMode\Messenger\LiftIncident`, which carries the identifier of the incident and nothing else,
delayed until its end. Its handler, registered by the bundle, records the end once it is due; an incident extended
since waits for the message of its extension. Route it to a transport that supports delays:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            async: '%env(MESSENGER_TRANSPORT_DSN)%'
        routing:
            Phil\IncidentMode\Messenger\LiftIncident: async
```

`lifting.messenger: false` sends no message, and the sweep alone records the ends.

## The recurring sweep

A transport may lose a message. With Symfony Scheduler installed, the bundle registers `IncidentSchedule`, the schedule
`incident_mode`, which sends the library's `LiftExpiredIncidents` every five minutes: its handler records the end of
every incident past it, a hundred at a time. A worker consumes it:

```sh
php bin/console messenger:consume async scheduler_incident_mode
```

`lifting.schedule.name` and `lifting.schedule.frequency` change its name and its frequency; `lifting.schedule: false`
leaves it out. Two workers that record the same end send its event once: the library lifts by a conditional update.

### The state of the schedule

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to `scheduler.schedules.incident_mode`.
The schedule keeps its last run in the pool `cache.scheduler`, built on `cache.app`, so that a worker that restarts
resumes where the last one stopped, and, when the service `lock.factory` exists, it runs under the lock
`scheduler_incident_mode`, in one worker at a time. After a stop, the sweeps missed meanwhile make one: a sweep lifts
every incident whose end has come when it runs. With another `lifting.schedule.name`, the options follow that name.

The application's own options pass over these ones, for instance:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        incident_mode:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, without a `lock_factory`, drops both the state and the lock. `cache.app` keeps its items on the file
system by default, and `lock.factory` takes the store the application gives the Lock component, such as `LOCK_DSN` in
Symfony's recipe: when the workers of the schedule run on several hosts, give them a pool and a lock store they share,
such as Redis or a database, or each host keeps a state and a lock of its own. A lock only keeps two workers from
sending the same run: a message Messenger delivers again after a failure still reaches the handler a second time.

## Without Messenger

When the bus is not there, the bundle registers neither the message nor the schedule, and a cron job records the ends:

```cron
*/5 * * * * php /srv/app/bin/console phil:incident:lift --expired
```

## In a worker

The bundle's services keep nothing between requests: every answer reads the incidents in force at that moment, so
that a long-running worker sees an incident end at its end.
