# Integrations

What the bundle wires around `ActiveTenant`: the tenant context, the request listener, the switch, the
`#[CurrentTenant]` argument, Messenger, the console and Twig. The tenant of each host, the shops, authentication per
tenant and mail per tenant have pages of their own: [hosts-and-shops.md](hosts-and-shops.md),
[authentication.md](authentication.md) and [mail.md](mail.md).

## The tenant context

`Application\TenantContext` holds the tenant the current unit of work acts in — a request, a message, a command.
`ActiveTenant` decides which tenant an account acts in; the context holds the decision for the code that runs
after it.

| Method | Behaviour |
|---|---|
| `current(): ?TenantId` | The active tenant, or `null` |
| `require(): TenantId` | The active tenant; throws `NoActiveTenant` when there is none |
| `enter(TenantId $tenant): void` | Makes the tenant active and calls `activate()` on every activation; when a guarded one refuses, nothing changes and the refusal is thrown; when one fails, every activation is deactivated, no tenant is active, and the failure is thrown again |
| `leave(): void` | Makes no tenant active and calls `deactivate()` on every activation, all of them even when one fails; the first failure is thrown once they are all reached |
| `within(TenantId $tenant, callable $work): mixed` | Runs the work in the tenant, then returns to the tenant active before, or to none, even when the work throws or the tenant cannot be entered; a refused tenant changes nothing, and a refused return ends in no tenant |

The context is left between requests (`kernel.reset`), so a long-running server never carries a tenant from one
request to the next.

### Activations

An activation follows the context: `Application\Contract\TenantActivation`, with `activate(TenantId)` and
`deactivate()`. The bundle ships one, `DoctrineTenantActivation`, which sets the tenant on the `phil_tenancy`
filter of every entity manager that has it enabled, and on leaving enables the filter afresh — a new instance,
with no tenant, that matches no tenant-scoped row. A manager whose filter is disabled or suspended for
cross-tenant work is left alone.

Add your own for anything else that follows the tenant — a cache namespace, a log context, a storage prefix. Any
service implementing the interface is tagged `phil_tenancy.activation` by autoconfiguration:

```php
final readonly class TenantLogContext implements TenantActivation
{
    public function __construct(private TenantLogProcessor $processor) {}

    public function activate(TenantId $tenant): void { $this->processor->tenant = $tenant->value; }

    public function deactivate(): void { $this->processor->tenant = null; }
}
```

An activation that cannot follow every change implements `Application\Contract\GuardedActivation`, which adds
`assertCanActivate(TenantId)`. The context asks every guarded activation before it changes any: an exception thrown there
leaves the tenant before active, with its entities, its connection and its transaction. `DoctrineTenantActivation` refuses
[work not written yet](doctrine-filter.md#work-not-written-yet) that way. Leaving a tenant is never asked: `deactivate()`
must always succeed.

## The request listener

`Infrastructure\Http\ResolveActiveTenant` runs on each main request, on `kernel.request`, with no priority of its own:
its tag places it after `router_listener`, so that the route is known, and after `security.firewall` — or
`debug.security.firewall`, its traceable replacement in debug —, so that the reachable tenants can read the
authenticated account. A listener of the application that must run before or after it names
`ResolveActiveTenant::class` in its own `before` or `after`.

| Resolution | What the listener does |
|---|---|
| `Outcome::Active` | Enters the tenant: the filter is set before the first query |
| `Outcome::SelectionRequired`, with `request.selector_route` | Redirects to the selector; on a safe request (`GET`, `HEAD`), with the requested URI as `target` |
| `Outcome::SelectionRequired`, without a selector route | Carries on in no tenant |
| `Outcome::NoneReachable` | Carries on in no tenant: the account stays signed in, and tenant-scoped entities match nothing |

Sub-requests share the main request's tenant. The selector route, `phil_tenancy_switch` and
`request.ignored_routes` are not resolved, so an account that must choose can reach them; they run in no tenant.

The steps `phil/identity-provider-bundle` and `phil/terms-bundle` require of an account — the second factor, the terms to
accept, and the logout of OpenID Connect — are resolved but never redirect to the selector
(`ResolveActiveTenant::REQUIRED_STEPS`): the account finishes them first, then chooses its tenant. A step of the
application that every account must take, on a page the selector itself is sent to, is listed in
`request.ignored_routes`; otherwise the two send the account to each other for ever.

A request already in a tenant — one whose host serves it — is not resolved again, but a signed-in account must reach
that tenant (`ActiveTenant::canReach()`), whatever the route: otherwise the listener throws an
`AccessDeniedHttpException`, a `403`. With the reachable tenants and this listener,
[the authentication per tenant](authentication.md) lets a session opened in no tenant, on a central domain whose cookie
the hosts share, through to the host of a tenant; this check keeps it out of the tenants its account cannot reach. A
visitor who is not signed in — no token, or a token without a user — stays in the host's tenant. The listener reads
`security.token_storage` when SecurityBundle registers it; without it, nothing tells a visitor from an account, and the
reachable tenants decide for every request.

## The switch

The bundle's controller takes the selector's form: import its route, then post to it.

```php
// config/routes/phil_tenancy.php
return static function (RoutingConfigurator $routes): void {
    $routes->import('@PhilTenancyBundle/config/routes.php');
};
```

```twig
<form method="post" action="{{ path('phil_tenancy_switch') }}">
    <input type="hidden" name="target" value="{{ app.request.query.get('target') }}">
    <select name="tenant">
        {% for tenant in reachable_tenants() %}
            <option{% if tenant == active_tenant() %} selected{% endif %}>{{ tenant }}</option>
        {% endfor %}
    </select>
    <button>Switch</button>
</form>
```

| Request | Response |
|---|---|
| `POST /tenant/switch`, a reachable `tenant`, from this site | `ActiveTenant::switchTo()`, then a redirect to `target` |
| `target` missing or not a path of this site | A redirect to the site's root: `//host`, `/\host`, an absolute or a relative URL, and a target holding a control character or whitespace (browsers drop a tab or a line break, so `/<TAB>/host` would be read as `//host`) are never followed |
| A tenant out of reach, or a malformed reference | 403; the remembered choice is left as it was |
| Posted from another site | 403 |

The form is accepted from this site only: `Sec-Fetch-Site: same-origin` when the browser sends it, otherwise an
`Origin` that is the site's own. That check replaces a CSRF token for this form; a browser that sends neither
header is refused.

## `#[CurrentTenant]`

```php
use Phil\TenancyBundle\Infrastructure\Attribute\CurrentTenant;

public function invoices(#[CurrentTenant] TenantId $tenant): Response { /* … */ }

public function home(#[CurrentTenant] ?TenantId $tenant): Response { /* … */ }
```

The argument receives the context's tenant. With no tenant active, a nullable argument receives `null` and any
other is a 403.

## Messenger

`TenantMiddleware` carries Messenger's `#[AsMessageMiddleware(bus: '*')]`, and the bundle registers it
autoconfigured: it goes on every bus, in front of the middleware that sends and handles the message, and before the
Doctrine middleware of an entity manager, `doctrine_ping_connection`, `doctrine_close_connection`,
`doctrine_open_transaction_logger` and `doctrine_transaction`, and of a DBAL connection alone,
`doctrine_dbal_ping_connection`, `doctrine_dbal_close_connection`, `doctrine_dbal_open_transaction_logger` and
`doctrine_dbal_transaction`, so that the connection they ping, close or open a transaction on is the tenant's.
`TenantMiddleware::BEFORE` lists the eight. `TenantStampMiddleware`, registered the same way, goes before
`dispatch_after_current_bus`: it stamps a message with the tenant it is dispatched in, the moment it is dispatched.
Nothing needs listing.

`debug:messenger --middleware` prints the middleware of each bus in the order they are called, so the order the
container ended with can be read rather than assumed:

```bash
bin/console debug:messenger --middleware
```

On a bus whose configuration lists the Doctrine middleware, `Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware`
comes before every `messenger.bus.<bus>.middleware.doctrine_*` and `messenger.bus.<bus>.middleware.doctrine_dbal_*`
entry, and all of them come before `send_message` and `handle_message`. For a default bus that lists the four
middleware of a DBAL connection, the part of the list that matters reads:

```text
Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware
messenger.bus.default.middleware.doctrine_dbal_ping_connection
messenger.bus.default.middleware.doctrine_dbal_close_connection
messenger.bus.default.middleware.doctrine_dbal_open_transaction_logger
messenger.bus.default.middleware.doctrine_dbal_transaction
messenger.bus.default.middleware.send_message
messenger.bus.default.middleware.handle_message
```

A bus that shows a Doctrine middleware above the tenant middleware is one whose configuration lists the tenant
middleware after it: move it up in the configuration of that bus.

A bus whose configuration lists it keeps it where the configuration puts it, for an application that writes the order
out:

```yaml
framework:
    messenger:
        buses:
            messenger.bus.default:
                middleware:
                    - Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware
```

`TenantStampMiddleware` stays on every bus, in front of `dispatch_after_current_bus`, whether the configuration lists
`TenantMiddleware` or not.

To keep them off the buses the configuration does not list, redefine the services without autoconfiguration:

```yaml
# config/services.yaml
services:
    Phil\TenancyBundle\Infrastructure\Messenger\TenantStampMiddleware:
        autoconfigure: false
        arguments: ['@Phil\TenancyBundle\Application\TenantContext']
    Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware:
        autoconfigure: false
        arguments: ['@Phil\TenancyBundle\Application\TenantContext']
```

Listed in the configuration of a bus, a middleware comes after Messenger's own, `dispatch_after_current_bus` included:
a message a handler dispatches with `DispatchAfterCurrentBusStamp` is then stamped only once it is let go, in a worker
after the tenant is left. Keep `TenantStampMiddleware` autoconfigured where that matters.

| Envelope | What the middleware do |
|---|---|
| Dispatched in a tenant, without `TenantStamp` | `TenantStampMiddleware` adds `TenantStamp` with the tenant's reference |
| Dispatched in a tenant, with a `TenantStamp` already | Keep it; handled synchronously, in the dispatcher's tenant |
| Dispatched in no tenant, with a `TenantStamp` | Handle it in that tenant, then return to none |
| Dispatched in no tenant, without a stamp | Add nothing |
| Consumed by a worker, with a `TenantStamp` | Handles it in that tenant, then leaves the tenant, even when the handlers entered another one or failed |
| Consumed by a worker, without a stamp | Handles it in the tenant active then — none in a worker, where the filter fails closed — then leaves the tenant |
| Received from the `sync://` transport, with a `TenantStamp` | Handles it in that tenant, then returns to the tenant of the request or command |
| Received from the `sync://` transport, without a stamp | Handles it in the tenant of the request or command |

The stamp carries the reference as a string, which every transport serializer keeps, and nothing else of the
tenant: no name, no setting, no personal data. Its constructor refuses a value that is not a valid reference. A
message handled synchronously is handled in the dispatcher's tenant. The stamp is trusted as it is: build it from the
active tenant, never from the input of a request.

### The messages a handler dispatches

A handler runs in the tenant of its message, so a message it dispatches is stamped with that tenant, whether it goes to
a transport or is handled at once. One dispatched with `DispatchAfterCurrentBusStamp` is held back by Messenger until
the message being handled is; `TenantStampMiddleware` stamps it before it is held back, and in a worker, which has left
the tenant by the time it is handled, `TenantMiddleware` handles it in the tenant of its stamp. A handler that enters
another tenant with `TenantContext::within()` dispatches in that one.

`TenantStamp` is not one of Messenger's `PropagatedStampInterface` stamps on purpose: a propagated stamp would follow the
message being handled, and a message dispatched in another tenant would carry the wrong one.

Messages stay short and carry identifiers: a message that acts on heavy content carries the identifier of that
content, or uses the claim check of Messenger, rather than the content itself. A message a worker consumed carries
Messenger's `ConsumedByWorkerStamp`: the middleware leaves the tenant once it is handled or has failed, in the process
that handled it, so no tenant is carried from one message to the next, whether Symfony resets the services between
messages (`kernel.reset`) or not. Mail queued in a tenant is sent in that tenant ([mail.md](mail.md)).

### Workers and `--concurrency`

`messenger:consume --concurrency=N` makes the worker a parent process that fetches the messages and hands each to one
of at most N child processes, each of which boots the whole application. The bus — this middleware, the Doctrine
middleware and the handlers — runs in the child; `WorkerMessageHandledEvent`, `WorkerMessageFailedEvent`, the
acknowledgement and the retry run in the parent. The child resets its services after each message by default, every N
messages with `--no-reset=N`, never with `--no-reset`. An application that ends a message on those worker events, or
counts on `kernel.reset`, leaves the child with the tenant, the transaction or the locks of the message before: end
the unit of work in a middleware of the bus instead, as this one leaves the tenant and `phil/tenancy-database-bundle`
rolls back the transactions left open.

Each child opens its own connections. A worker started with `--concurrency=N` holds up to N times the database
connections of a worker without it: add up the workers of every host per database server, keep the sum under the
server's connection limit next to what the web servers hold, and watch the open connections per server.

The children learn how to spread each kind of message. Messages are grouped by bus, transport and class; the first
message of a group runs alone while the others of its group wait, to find out whether a batch handler takes it. A group
whose handler batches is then pinned to one child; any other is spread over every child. What was learned lives in the
parent's memory: every restart — `--time-limit`, `--memory-limit`, a deployment, a crash — learns it again, the first
message of each group alone. So:

- **Slow classes on a transport of their own.** A message that waits behind the first, slow message of its group, or
  behind a busy pool, waits for nothing it needs.
- **A second `messenger:consume` for what is urgent.** Its own transport, its own worker, without `--concurrency` when
  its handlers are short: the parent of a pool becomes the bottleneck for short messages.
- **`--time-limit` from the slowest handler.** Well above it, so that a worker does not stop in the middle of its
  longest message, and long enough that the first message of each group, alone after each restart, is a small share of
  the time.
- **`--memory-limit` for leaks.** It stops a child that grows, and the parent replaces it without learning the groups
  again. The parent checks the same limit against its own memory and, past it, stops the whole worker, which learns
  every group again when it starts. It is not a way to bound the duration of the worker.
- **`--concurrency` only for slow handlers.** Handlers that wait on the network or a disk gain from it; short ones gain
  nothing. With batch handlers, each group stays on one child, so the gain is capped by the number of groups that batch:
  several workers suit a single batching class better.

Since Symfony 8.2.0, the parent no longer sends a periodic flush to a child that is inside a handler (symfony/symfony
#68459), so a slow handler no longer holds the parent and the other children until it ends. A worker that stops still
flushes every child, and waits for the busiest.

A batch handler that serves several tenants receives the messages of one group, whichever tenant each belongs to, and
its flush runs in the tenant of the message that triggered it. It reads the tenant of each message as the message
reaches it — `TenantContext::current()` — keeps it beside the message, and processes the batch one tenant at a time:
each group of messages inside `TenantContext::within()` for its tenant, flushed on its own, its messages acknowledged
together once it succeeds, or each rejected with the failure when it fails. Two tenants are never written in one flush.

## FrankenPHP's worker mode

An application served by FrankenPHP in worker mode, which keeps the kernel and the tenant context from one request to
the next, runs FrankenPHP 1.14.3 or later, a security release. Its notes list six flaws of FrankenPHP, three medium and
three low. One is in worker mode: on a file system that ignores case, a request for `/Index.php` ran the worker script
outside worker mode, without the `env` of its `worker` block. Two have no fix in the code and are avoided by the
installation: a document root on a FAT file system (GHSA-qvv6-x7vg-cj95), and the directory an embedded application is
extracted to, on a shared machine (GHSA-232x-8crf-5xq4). Release 1.14.2 fixed three others in worker mode: the session
ID of a request in the `SID` constant, the body read from `php://input` or the code run after the handler could outlast
the request. Two earlier flaws depend on the configuration. A `match` rule that sends requests to a worker, in an
application that routes on `PATH_INFO`, is open to GHSA-hg2f-3j3f-v3r3: declare the worker by its `file`, without a
`match` rule. A `root` of `php_server` built from a value of the client, such as `{query.tenant}`, is open to
GHSA-h69m-723r-5w86 and GHSA-629j-9g2w-m748: give `root` a fixed directory. The tenant is resolved by the application,
never by a `root` per tenant. A third, in `getenv()`, needs OPcache's JIT, which is off by default
(GHSA-2v8j-j26h-cpx5).

A worker never seeds `mt_rand()`, `rand()` or `shuffle()` again between requests: a value an outsider must not guess is
drawn with `random_int()` or `Random\Randomizer`. The bundle draws none of its values with those functions.

## The console

Every command gets a `--tenant` option, and runs in that tenant:

```bash
bin/console app:monthly-report --tenant=retail
```

A command line belongs to an operator, not to an account: the tenant is not checked against reachable tenants.
Without the option the command runs in no tenant. A command that declares its own `--tenant` keeps it, and the
bundle stays out of its way. A malformed reference stops the command with `InvalidValue`. `console: false` turns
the option off.

The links the command makes, like those of a message's handler, name the
[host of the tenant](hosts-and-shops.md#links-outside-a-request).

## Twig

| Function | Returns |
|---|---|
| `active_tenant()` | The active tenant's reference, or `null` |
| `reachable_tenants()` | The references the account can switch to, in the provider's order |

Both are registered when `twig/twig` is installed and `reachable_tenants` is configured.
