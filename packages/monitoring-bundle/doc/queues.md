# Messenger queues

## The page

Import `config/routes/queues.php` behind the application's firewall. The page shows:

- every transport Messenger knows, with the number of its messages — `not counted` for a transport that cannot count —, the
  failure transports marked, and how long its due messages have waited when it is under `queue_wait`;
- for each failure transport, its first failed messages, up to `queues.failed_limit`: the id, the class of the message,
  the class of the last error, the transport it failed on, its retries on that transport, and when it
  last failed.

The number is the one the transport gives. The Doctrine transport counts the messages it would deliver now: neither
those sent with a delay that has not passed, nor those a worker is handling.

A transport that cannot be read is shown as `unavailable`, its error logged; the others are shown. Each is read in turn:
keep the connection timeouts short.

Neither the content of a message nor the text of its error is read: either may carry personal data. Use
`bin/console messenger:failed:show <id>` to look into one message, where the console's access applies.

## The wait

A count lets a single message waiting for an hour pass. For a transport of Doctrine under `queue_wait`, the page also
shows, among the messages due — those no worker holds whose `available_at` has passed —, two durations:

- the **age** of the oldest, since it was sent: `oldest sent 18 min 5 s ago`;
- the **delay** of the most overdue, since its `available_at`: `most overdue late by 4 min`.

A message sent with a `DelayStamp` for 18:00 is not due before: it waits without being late, and is counted from 18:00.
Its age counts the delay its sender asked for, its delay does not, so the delay tells workers falling behind. A
transport without messages due shows `no message due`; one outside `queue_wait`, `not measured`.

A message a worker has taken is not due while it is handled. When the worker stops before the end, the message stays in
the table, and Messenger delivers it again once the `redeliver_timeout` of the transport has passed: it is then due
again, late since the end of that timeout, its age still counted from its sending.

```yaml
phil_monitoring:
    queue_wait:
        async: { max_delay: 600, max_age: 3600 }
        mails: { connection: queues, table: messenger_messages, queue_name: mails, redeliver_timeout: 7200 }
```

`connection`, `table`, `queue_name` and `redeliver_timeout` are those of the transport's DSN or options, `default`,
`messenger_messages`, `default` and 3600 seconds unless set. Copy a `redeliver_timeout` changed on the transport: with a
shorter one here, a message still being handled would count as due.

Each transport registers the check `messenger_wait.<transport>`, degraded past either of two thresholds, in seconds, and
up whatever the wait without them:

- `max_delay`, when the most overdue message is late by more: the workers are stopped or fall behind;
- `max_age`, when the oldest due message was sent longer ago. Unlike the delay, the age does not start over when a
  message left by its worker is due again. It counts the delay of a `DelayStamp`: set `max_age` above the longest one
  sent to the transport.

The dates of the table are written in UTC, and read in UTC whatever the time zone of PHP or of the clock; a date out of
the format of the platform throws `InvalidValue`, so that the check is down rather than up with messages hidden.

Messenger gives no time for the messages of a receiver: for another transport — Redis, AMQP —, implement
`QueueWaitReader` and register a `QueueWaitCheck` with it; the page measures only the transports of `queue_wait`.

## Its actions

Each failed message has two forms, posted with a CSRF token of the id `phil_monitoring_queues`:

- **Retry** dispatches the message again, to the transport it failed on, and removes it from the failure transport;
- **Remove** removes it from the failure transport.

Both redirect to the page with `303 See Other`. A transport that is not a failure transport, or a message that is not
there, answers `404`; a missing or wrong token, `400`. With stateless CSRF tokens, add the id to
`framework.csrf_protection.stateless_token_ids`.

From the console, `bin/console messenger:failed:remove <id>` removes one message. To keep the failures for a limited
time, run the command below from a scheduler, for each failure transport with `--transport`. What is removed cannot be
retried any more, and a message without a known failure time is never selected.

```sh
bin/console messenger:failed:remove --failed-before='-30 days' --force
```

## Who sees it

The page and its actions ask the authorization checker for `queues.role`, `ROLE_ADMIN` by default. A user without it
meets the firewall's answer to a denied page: a login page for an anonymous visitor, `403` for a user.

The page is served only when the application has a Messenger bus, Twig, the router, the authorization checker and the
CSRF token manager; without one of them, `MonitoringPass` removes its controller, and its routes, if imported, find
none. `queues.enabled: false` removes the page and the queues altogether.

## Its layout

Outside an EasyAdmin back office, the page extends `queues.layout`, which defines the blocks `title` and `content`. The
bundle's own layout is a plain page that asks robots not to index it; give the layout of the application's back office
to have the page inside it, with its navigation and its styles. On an EasyAdmin dashboard, `queues.layout` is not used:
see below.

The page also receives `routes`, the route name of each action by `index`, `retry` and `remove`: the bundle's, or the
dashboard's. A page the application overrides in `templates/bundles/PhilMonitoringBundle/` posts its forms through it,
so that they stay on the dashboard in a back office.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philmonitoring/monitoring.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and
follows the light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply
inside an element of the class `phil-monitoring`.

## Its language

The page's texts and the label of its menu link are in the `phil_monitoring` domain, in English and French; the
translator gives them in the request's locale. An application translates them into another language with a catalog
`translations/phil_monitoring.<locale>.php` of its own, or changes one of them by redefining its key. Without the
translation component, the page shows the keys.

## In an EasyAdmin back office

With EasyAdminBundle (5.11.2 or later) registered, the bundle grafts the same page on every dashboard through
`#[AdminRoute]`, with the same role, token, answers and forms. EasyAdmin names its routes after the dashboard's:

| Route under the dashboard `admin` | Path under the dashboard's | Same action as |
|---|---|---|
| `admin_queues_index` | `/queues` | `phil_monitoring_queues` |
| `admin_queues_retry` | `/queues/{transport}/{id}/retry` | `phil_monitoring_queues_retry` |
| `admin_queues_remove` | `/queues/{transport}/{id}/remove` | `phil_monitoring_queues_remove` |

On these routes the page renders in `@PhilMonitoring/easyadmin/layout.html.twig`, inside the dashboard's menu and
theme: the page's `title` becomes the page title and its `content` EasyAdmin's `main` block; the page keeps its own
heading, so EasyAdmin's content header is left out. Its forms and the redirection after an action stay on the routes of
the same dashboard. Importing `config/routes/queues.php` is then optional: without EasyAdmin, or for a page outside the
back office, the bundle's routes work as before.

The dashboard's menu links to the page:

```php
use Phil\MonitoringBundle\Infrastructure\EasyAdmin\MonitoringAdmin;

public function configureMenuItems(): iterable
{
    yield MonitoringAdmin::menuItem();
}
```

`MonitoringAdmin::menuItem()` gives a `MenuItem::linkTo()` on the controller's `index` action, labelled `menu.queues`
of the `phil_monitoring` domain with the icon `fa fa-layer-group` unless given others. Cover the dashboard's path with the firewall,
as for any page of the back office; the page and its actions still check `queues.role`.
