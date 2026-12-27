# Installation

```sh
composer require phil/virtual-queue
```

The package needs PHP 8.5 or later, and nothing else.

## A first line

A line serves one booth or one activity for one session or one day. Its policy holds the rules; every setting is
checked when the policy is built, and `InvalidPolicy` names the one out of range.

```php
use Phil\VirtualQueue\Line;
use Phil\VirtualQueue\QueuePolicy;

$policy = new QueuePolicy(
    capacity: 600,          // tickets given in all
    maxPartySize: 6,        // people per ticket
    returnWindow: 600,      // seconds a called visitor has to come
    maxRequeues: 1,         // second chances after a missed call
    serviceSeconds: 90,     // one party, until the pace is measured
    reminderPositions: 3,   // remind when fewer than 3 parties are ahead
    reminderSeconds: 600,   // or when the wait falls to 10 minutes
);

$line = new Line($policy);
```

| Setting | Range | Default |
|---|---|---|
| `capacity` | 1 to 20,000 | 1,000 |
| `maxPartySize` | 1 to 1,000 | 8 |
| `returnWindow` | 30 seconds to a day | 600 |
| `maxRequeues` | 0 to 10 | 1 |
| `serviceSeconds` | 1 second to a day | 120 |
| `throughputWindow` | 60 seconds to a day | 1,800 |
| `minSamples` | 1 to 1,000 | 3 |
| `reminderSeconds` | 0 (never) to a day | 600 |
| `reminderPositions` | 0 (never) to the capacity | 3 |
| `groupSize` | 1 to the capacity, or null | null |
| `maxStepsBack` | 0 (never) to 10 | 1 |

## Times

Every method that changes a ticket takes the current time, from the application's clock: the library reads no clock
of its own, which keeps it testable and the same on every server. Times are kept as whole seconds, in UTC. A time
earlier than the latest time a ticket knows — a server whose clock runs a little behind — is taken as that latest
time, so the times of a ticket never go back.

## One request

The application loads the line, changes it and saves it in one transaction:

```php
$line = $codec->decode($row->state);
$line->expire($clock->now());
$called = $line->callNext($seats, $clock->now());
$row->save($codec->encode($line), expectedVersion: $loadedVersion);
```

[Storage](storage.md) explains the codec and how two requests at once stay correct.
