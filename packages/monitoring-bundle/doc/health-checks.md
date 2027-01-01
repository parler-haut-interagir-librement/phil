# Health checks

## The checks of the bundle

| Check | Up | Degraded | Down |
|---|---|---|---|
| `DatabaseCheck` | The connection answers the platform's `SELECT 1`. | | The connection or the query throws. |
| `CachePoolCheck` | A probe is saved, read back and deleted. | | The pool refuses to save, loses the value, or throws. |
| `MessengerTransportCheck` | The transport holds its threshold of messages or fewer, or cannot count them. | It holds more than its threshold. | The count throws. |
| `FilesystemCheck` | The directory exists and is writable, with its free space when a threshold is set. | Its disk has less free space than the threshold. | The directory is missing or not writable. |
| `FlysystemCheck` | A probe file of its own, `.phil-monitoring-probe-` and 16 random hexadecimal digits, is written, read back and deleted at the root of the storage, deleted even when it cannot be read back, so that checks run at the same time never disturb one another. | | The storage loses the file, or throws. |
| `QueueWaitCheck` | No message is due, or the most overdue is late by `max_delay` or less and the oldest was sent `max_age` ago or less; a threshold not set is not checked. | The most overdue message is late by more than `max_delay`, or the oldest was sent more than `max_age` ago. | The reading throws. |
| `HeartbeatsCheck` | No declared task is late. | A task is late; the summary names it. | |

A check that throws counts as down: its exception is logged at the error level, with the name of the check, and the
summary names only the class of the exception — its message could carry a host, a path or a credential. A check that
loses no data but slows the site is degraded, not down: readiness answers `503` only when a check is down, since a
monitor then takes the site out of service.

The checks run one after the other, in the order they are registered — the bundle's, in the order of the
configuration, then the application's —, on every readiness probe and every call to the detailed view. Each is timed on
the application's clock. A check cannot be interrupted once started: keep each one fast, and give the clients it uses
their own timeouts, such as the connection timeout of a database or a Redis client.

## Incident thresholds

A check that fails once — a dropped connection, a slow restart — need not take the site out of service. Two thresholds
ask for consecutive rounds before the status changes:

```yaml
phil_monitoring:
    health:
        consecutive_failures: 3     # rounds down in a row that open an incident
        consecutive_successes: 2    # rounds not down in a row that close it
```

| Round | Reported | Summary |
|---|---|---|
| down, first | degraded | `Failing, 1 of 3: connection refused` |
| down, second | degraded | `Failing, 2 of 3: connection refused` |
| down, third | down, the incident opens | `connection refused` |
| up during the incident | down | `Recovering, 1 of 2: 3 ms` |
| down during the recovery | down, the same incident | `connection refused` |
| up, then up again | up on the second, the incident closes | `3 ms` |

A failure starts the successes over, and a success the failures. A degraded round counts as a success: only a check
down opens an incident. The detailed view gives `incident_since`, the moment the incident opened, while it is open.

The thresholds count rounds, not minutes: every round counts, whoever runs it — the readiness probe of each load
balancer, the detailed view, `phil:monitoring:health`. Set them after the cadence of the probes: three failures under a
probe every ten seconds open an incident after about thirty. Two rounds at the same moment may count as one.

The streak of each check is kept in `cache_pool`, under `CacheCheckStreakStore::KEY_PREFIX` and the hash of its name:
a pool shared by every server, and that does not evict. A lost streak forgets its incident, which opens again only
after as many failures as the threshold. A pool that fails is logged, and the round reported as it ran. At 1 and 1, the
defaults, nothing is kept and every round is reported as it ran.

The summaries are for people, in the default language of the site, `kernel.default_locale`, in English or French, and in
English for another: a monitor reads `status`, never `summary`. A check of your own writes its summary itself; only
`Failing` and `Recovering` before it are translated.

## The endpoints of the monitors

| Route | Path under the prefix | Answer |
|---|---|---|
| `phil_monitoring_live` | `GET /live` | `200 {"status":"up"}` while the application answers; no check runs. |
| `phil_monitoring_ready` | `GET /ready` | `{"status":"up"}`, `"degraded"` or `"down"`; `503` when down, `200` otherwise. |
| `phil_monitoring_details` | `GET /details` | Every check, task and the maintenance; for the bearer of the token only. |

Liveness tells an orchestrator whether to restart the process; readiness tells a load balancer or an uptime monitor
whether to send traffic. Every answer is JSON with `Cache-Control: no-store` and `X-Robots-Tag: noindex`, so that no
proxy serves a stale status.

## The detailed view

```sh
curl -H 'Authorization: Bearer <token>' https://example.com/_health/details
```

```json
{
    "status": "degraded",
    "checked_at": "2026-11-08T10:00:00+00:00",
    "checks": [
        {"name": "database.default", "status": "up", "summary": "Answers.", "duration_ms": 2, "incident_since": null},
        {"name": "messenger.failed", "status": "degraded", "summary": "3 messages waiting, over 0.", "duration_ms": 1, "incident_since": null}
    ],
    "heartbeats": [
        {"task": "backup", "state": "on_time", "last_beat_at": "2026-11-08T03:00:00+00:00", "due_by": "2026-11-09T04:00:00+00:00"}
    ],
    "maintenance": null
}
```

The token is `health.token`, compared in constant time with the whole `Authorization` header. Without a token
configured, the view answers `404`; with the wrong one, `401` with `WWW-Authenticate: Bearer`. The token travels in a
header only, never in the address, where logs and proxies would keep it. Keep it in an environment variable or a
secret, and give each monitor that needs the details the same token.

The status code of the view follows readiness: `503` while a check is down.

## A check from the command line

```sh
bin/console phil:monitoring:health
```

prints one line per check and the overall status, and fails while a check is down. With `--format=json`, it writes
the report of the detailed view instead — `status`, `checked_at` and `checks` — with the same exit code.

## Symfony AI Mate

The bundle is an extension of [Symfony AI Mate](https://symfony.com/doc/current/ai/components/mate.html), the command
line that gives a coding agent the tools of a project, in development: `extra.ai-mate` of its `composer.json` points
Mate at `src/Integration/Mate/` and `config/mate.php`. Once `symfony/ai-mate` is installed (`composer require --dev
symfony/ai-mate`, 1.0 beta or later) and the extension enabled (`vendor/bin/mate discover`), the tool
`phil-monitoring-health` runs `bin/console phil:monitoring:health --format=json` in the project and returns its report.
A check that throws is reported by the class of its exception, never by its message, which may hold a password.

```sh
vendor/bin/mate tools:call phil-monitoring-health
```
