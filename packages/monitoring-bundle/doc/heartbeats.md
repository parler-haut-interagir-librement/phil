# Heartbeats

## Declaring the tasks

```yaml
phil_monitoring:
    heartbeats:
        tasks:
            backup: { every: 86400, grace: 3600 }   # once a day, an hour of grace
            invoices: { every: 300 }                # every five minutes
```

A task is expected to beat every `every` seconds. It is late once its last beat is older than `every` and `grace`
together; a task that never beat since the beats are kept is `never`, and is not alerted, so that a deployment does not
alert every task at once. Only a declared task beats: the store holds one entry per task of the configuration.

## Beating

From Symfony Scheduler, give the message the `HeartbeatTask` interface:

```php
use Phil\MonitoringBundle\Application\Contract\HeartbeatTask;

final readonly class BackUpDatabase implements HeartbeatTask
{
    public function heartbeatTask(): string
    {
        return 'backup';
    }
}
```

The task beats once the message's handler has returned, so a run that throws does not beat. A message naming a task
that is not declared is logged as a warning.

From a cron job, beat once the work succeeded:

```sh
0 3 * * * cd /srv/app && ./backup.sh && bin/console phil:monitoring:heartbeat backup
```

The command fails for a task that is not declared. From the application's code, `Heartbeats::beat()` answers whether
the task is declared.

Each beat is dated by the clock of the server that runs the task: keep the servers on time, with NTP. A beat up to 60
seconds ahead is kept over an earlier one; further ahead, it makes the check `heartbeats` degraded, and the next beat
replaces it, with a warning in the log.

## The dead-man switch

A round of the switch alerts every task late since its last alert, once: the task is marked, and stays quiet until it
beats again. Run a round every minute, on one schedule or one cron job only:

```php
use Phil\MonitoringBundle\Application\Message\WatchHeartbeats;
use Symfony\Component\Scheduler\RecurringMessage;

$schedule->add(RecurringMessage::every('1 minute', new WatchHeartbeats()));
```

```sh
* * * * * cd /srv/app && bin/console phil:monitoring:watch
```

The command prints every task and fails while one is late, for a cron that mails its failures.

## One alert for several workers

Each round alerts a task under a lock of Symfony Lock named `phil_monitoring.heartbeat.<task>`, taken without waiting
and held `heartbeats.lock.ttl` seconds at most, 30 by default. A round that finds the lock taken skips the task; the
round holding it reads the alert mark again before notifying, so two workers, or two servers, never alert the same
lateness twice — even when a second schedule runs by mistake.

```yaml
framework:
    lock: '%env(LOCK_DSN)%'        # a store every server shares: Redis, Valkey, a database…

phil_monitoring:
    heartbeats:
        lock:
            factory: lock.factory  # the application's LockFactory
            ttl: 30
```

The guarantee holds across servers only when the store of the lock factory is shared: the default `flock` store of
FrameworkBundle covers the workers of one server. A lock store that fails is logged at the error level and the task
waits for the next round; a lock that cannot be released is logged as a warning and expires on its own.

### Lock lifetime

The lock's lease expires after `heartbeats.lock.ttl` seconds, so that a round that dies does not keep the task from
being alerted. A round renews it, and checks it is still its own, after it reads the alert mark again — a round whose
lock expired meanwhile leaves the task to the round that holds it now —, then after each send.

A send that outlasted the lock is logged as a warning, `The alert of the scheduled task {task} outlasted its lock:
another round may have sent it too.`, and is not done again. The round then goes on with the other channels only when it
can take the lock again; when another round holds it, that one sends the rest.

Keep `ttl` above the longest send of the notifier, not above their sum: the timeout of its transport when it sends at
once — an HTTP chat transport waits up to the HTTP client's timeout, 60 seconds by default, above the default `ttl` of
30 —, or a few seconds when the notifier sends through Messenger and the round only dispatches a message. A warning in
the log means a send took longer than `ttl`: raise `ttl`, lower the transport's timeout, or send through Messenger.

## The alerts

Each alert is a `Notification` of Symfony Notifier, on the channels and with the importance of `heartbeats.alerts`:

> Scheduled task "backup" is late
>
> It was expected to run again by 2026-11-09T04:00:00+00:00.

It goes to the admin recipients — `framework.notifier.admin_recipients` —, and once to the channel's default destination
for a chat channel, whatever the number of recipients. It names the task and the moment it was due only. Without
Notifier, the late tasks are marked and returned to the command, which prints them.

Each channel is sent to on its own, and an email or a text message to each recipient on its own; a recipient without an
email address, or without a phone number, is left out of that channel. What cannot be sent is logged at the error level
and tried again at the next round, without the others receiving the alert twice. Name the channels in
`heartbeats.alerts.channels` for this: without them, the channel policy of Notifier chooses, and the alert is one send,
tried again whole.

The "email" channel needs a sender, `framework.mailer.envelope.sender` or a `From` header, and, once
`symfony/twig-bridge` is installed, `twig/cssinliner-extra` and `twig/inky-extra`: without them, each alert fails and is
only logged. Make a task late once, and check that the email arrives, before counting on it.

The admin recipients come from the service of the `AdminRecipientsProviderInterface` alias, which Notifier points at
`notifier`. An application that decorates `notifier` with a class that does not implement the interface leaves the
alerts without an admin recipient: the "email" and "sms" channels then reach no one, and each such alert is logged as a
warning, `The alert of the scheduled task {task} has no admin recipient: its email or sms channel reached no one.`, the
task being marked all the same. The decorator implements `AdminRecipientsProviderInterface`, or the application points
the alias at a service that does:

```yaml
services:
    Symfony\Component\Notifier\AdminRecipientsProviderInterface: '@app.admin_recipients'
```

The late tasks also make the `heartbeats` check degraded, so that a monitor reading the detailed view sees them.
