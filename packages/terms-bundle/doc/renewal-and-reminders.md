# Renewal and reminders

## Renewal

A policy with `renew_after_days` asks its acceptance again once that many days have passed since the member's latest
acceptance of the version required or a later one. The gate then sends the member to the acceptance page as for a new
version; the new acceptance is added beside the earlier ones.

## The notices of a new version

With `notifications` enabled, `phil/notifications-bundle` carries the notices. The bundle declares the two types, with
the channels `site` and `email`, and ships their title and body in the `phil_notifications` domain, in English and
French. `published_type` and `reminder_type` rename them; with another name, the application writes the keys of that
type. The application changes a type like any other:

```yaml
phil_notifications:
    types:
        phil_terms.reminder: { channels: [email] }
```

Publishing a material version sends `phil_terms.published` to the audience `phil_terms:<policy>`. `OutstandingAudience`
turns it into the members who have not accepted the latest material version yet, when the notice is delivered rather
than when it is sent. Each notice is about the subject `phil_terms_policy:<policy>` and carries the version number as
its `version` data: identifiers only, which the application's templates turn into words and a link.

## Reminders

With `reminders` enabled, the schedule `phil_terms` dispatches `SendTermsReminders` at `reminders.frequency`, run by
`messenger:consume scheduler_phil_terms`. For each required policy, the handler reminds the members who will not be in
order `reminders.days_ahead` days from now — they have not accepted the version required then, a version taking effect
by then, or their acceptance lapses by then — of the version in force then, 500 members at a time.

The reminders and the notices go through a `TermsNotifier`: the one of `notifications`, or the service `notifier`
names, which may send them any other way.

### The state of the schedule

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to `scheduler.schedules.phil_terms`. The
schedule keeps its last run in the pool `cache.scheduler`, built on `cache.app`, so that a worker that restarts resumes
where the last one stopped, and, when the service `lock.factory` exists, it runs under the lock `scheduler_phil_terms`,
in one worker at a time. After a stop, the reminders missed meanwhile are sent once rather than once per missed run:
each run reminds the members who are not in order on the day it runs, and a second run would remind them again.

The application's own options pass over these ones, for instance:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_terms:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, without a `lock_factory`, drops both the state and the lock. `cache.app` keeps its items on the file
system by default, and `lock.factory` takes the store the application gives the Lock component, such as `LOCK_DSN` in
Symfony's recipe: when the workers of the schedule run on several hosts, give them a pool and a lock store they share,
such as Redis or a database, or each host keeps a state and a lock of its own. A lock only keeps two workers from
sending the same run: a message Messenger delivers again after a failure still reaches the handler a second time.

### Once a day, however many runs

The handler notes each reminder in `phil_terms_reminder` — policy, version, member and day, in the `timezone` of the
configuration — before it sends it, and the primary key refuses a second note: a member is reminded of a version once a day, whether the run comes
twice from two workers without a shared lock, from a redelivery of Messenger, or from a schedule more frequent than a
day. A batch the notifier fails to send is released, so that the retry sends it. Each run deletes the notes of the
days before, which no run can repeat.

A run that starts before midnight of that time zone and is delivered again after it counts as a run of the next day:
a site in `America/Toronto` reminds its members once in each of its own days, not from 20:00 or 19:00 to the next.

## Who is a member

The notices, the reminders and `phil:terms:outstanding` read the members from the `MemberSource` the configuration
names. Without one, the members are those who accepted a version of any policy: a member who never accepted anything
is not among them, so an application that must reach every member names its own source.
