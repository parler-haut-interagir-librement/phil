# Extension points

## A check of your own

A service implementing `Phil\MonitoringBundle\Domain\Contract\HealthCheck` is tagged `phil_monitoring.health_check`
(`PhilMonitoringBundle::HEALTH_CHECK_TAG`) by autoconfiguration, and runs in every round after the bundle's:

```php
use Phil\MonitoringBundle\Domain\Contract\HealthCheck;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;

final readonly class SearchIndexCheck implements HealthCheck
{
    public function __construct(
        private SearchClient $client,
    ) {
    }

    public function name(): string
    {
        return 'search';
    }

    public function check(): CheckOutcome
    {
        $lag = $this->client->indexingLag();

        return $lag > 300 ? CheckOutcome::degraded(sprintf('Indexing %d seconds behind.', $lag)) : CheckOutcome::up();
    }
}
```

A check answers `down` only when the site cannot work without what it checks. Its summary is shown to the bearer of
the monitoring token: never a secret, a host, a path or a person. A check keeps nothing between two rounds, and is fast,
since it runs on every readiness probe. A service registered without autoconfiguration carries the tag itself; the
checks run in the order they are registered.

## The heartbeat store

`heartbeats.store` names a service implementing `Phil\MonitoringBundle\Domain\Contract\HeartbeatStore`, which replaces
`CacheHeartbeatStore`: a database table, a key-value store. The store is shared by every worker and server.

| Method | What it does |
|---|---|
| `lastBeat()` | The last beat of a task; `null` for a task that never beat |
| `beat()` | Records a beat, and touches no alert |
| `isAlerted()`, `markAlerted()` | Whether the lateness that follows a beat was alerted in full |
| `deliveries()`, `markDelivered()` | What was already sent of that alert, each part by a string of the switch, to keep as it is |

The alert is kept with the beat it follows: for another beat, `isAlerted()` answers `false` and `deliveries()` an empty
list. A table of MySQL, MariaDB or PostgreSQL may keep it so:

```sql
CREATE TABLE heartbeat_delivery (
    task VARCHAR(100) NOT NULL,
    beat_at VARCHAR(32) NOT NULL,   -- the beat in UTC, with its microseconds
    delivery VARCHAR(191) NOT NULL, -- '' once the alert is complete
    PRIMARY KEY (task, beat_at, delivery)
);
```

On MySQL and MariaDB, add `CHARACTER SET utf8mb4 COLLATE utf8mb4_bin`: the tasks `Backup` and `backup` are otherwise
one.

## The streak store

Under incident thresholds, `CheckStreakStore` is aliased to `CacheCheckStreakStore`. To keep the streaks elsewhere,
alias it to a service of your own implementing `Phil\MonitoringBundle\Domain\Contract\CheckStreakStore`: `streak()`
answers an empty `CheckStreak` for a check never seen, and `save()` keeps the streak of a round. The store is read and
written once per check on every round, and shared by every server.

## The maintenance store

`MaintenanceStore` is aliased to the store `maintenance.store` chooses. To keep the maintenance elsewhere, alias it to a
service of your own:

```yaml
services:
    Phil\MonitoringBundle\Domain\Contract\MaintenanceStore: '@App\Maintenance\DatabaseMaintenanceStore'
```

`current()` is called on every request: answer fast, and read afresh rather than keep the state in the service.

## The read model

`Phil\MonitoringBundle\Application\Contract\MonitoringStatus` is the stable interface another bundle reads — a public
status page, a dashboard, a widget of a back office:

| Method | Answer |
|---|---|
| `health()` | A `HealthReport`: its `results`, each a `CheckResult` with its `name`, `outcome` and `durationMilliseconds`, its `checkedAt`, and its overall `status()`. |
| `heartbeats()` | A list of `HeartbeatStatus`: the `task`, its `state`, its `lastBeatAt`, its `dueBy`, `lateSince()` while it is late, and `aheadOfClock`. |
| `maintenance()` | The `MaintenanceState` in force — `since`, `retryAfterSeconds` — or `null`. |

Inject the interface, never `Monitoring`. Its methods and the value objects they answer keep their shape within a major
version. `health()` runs every check: a page shown to the public keeps its answer for a while — in a cache pool, for a
minute — rather than running the checks on every view.

## The templates

The maintenance page is `maintenance.template`; the page of the queues extends `queues.layout`. To change the page of
the queues itself, override `@PhilMonitoring/queues.html.twig` in `templates/bundles/PhilMonitoringBundle/`. Its
variables are `layout`, `queues` (a list of `QueueSummary`, each with its `waitMeasured` and `wait`, and with
`countFailed` and `waitFailed` when they could not be read), `failed` (the `FailedMessage` lists by failure transport,
`null` for one that could not be read), `routes` (the route name of each action, by `index`, `retry` and `remove`) and
`csrf_token`.
