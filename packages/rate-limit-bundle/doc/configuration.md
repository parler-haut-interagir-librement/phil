# Configuration

```yaml
phil_rate_limit:
    secret: '%kernel.secret%'          # the key of the hashed keys
    headers: draft                     # draft, legacy, both or none
    error_template: '@PhilRateLimit/too_many_requests.html.twig'
    cache_pool: cache.app              # where the limiters keep their state
    lock_factory: auto                 # lock.factory when it is defined, a service id, or null for none
    single_server: false               # accepts a store local to the server in prod
    network:                           # needs phil/ip-anonymizer
        enabled: false
        ipv4_prefix: 24
        ipv6_prefix: 48
    limiters:
        api:
            policy: sliding_window     # fixed_window, sliding_window, token_bucket, compound or no_limit
            limit: 100
            interval: '1 minute'
            key: ip                    # ip, user, user_or_ip, ip_route, token, or a KeyResolver service id
            amount: 1
            on_store_failure: auto     # auto, deny or allow: when the storage fails
        reset: { policy: fixed_window, limit: 5, interval: '15 minutes', key: ip_route, lock_factory: lock.factory }
        monthly: { policy: fixed_window, limit: 10000, interval: '1 month', anchor_at: '2026-01-01', key: user }
        contact: { policy: token_bucket, limit: 3, rate: { interval: '10 minutes', amount: 1 } }
        strict: { policy: compound, limiters: [api, reset] }
        shared: { service: limiter.anonymous_api }
        sessions: { policy: sliding_window, limit: 30, interval: '1 minute', storage: app.rate_limit_storage }
        search: { policy: sliding_window, limit: 30, interval: '1 minute', observe: true }
        penalty: { policy: fixed_window, limit: 10, interval: '1 hour' }
    forms:
        contact: contact
        signup: [{ limiter: api, key: ip_route }, contact]
    ban:                               # needs psr/cache
        enabled: false
        penalty: penalty               # the limiter that counts the refusals of a key
        duration: '1 hour'
        cache_pool: null               # the bundle's cache_pool when null
    abuse:
        enabled: true
        window: '1 minute'             # one log line per kind, client and route each window
        cache_pool: null               # the bundle's cache_pool when null; needs psr/cache
        ipv4_prefix: 24                # the network kept of the client; needs phil/ip-anonymizer
        ipv6_prefix: 48
```

## Options

| Option | Default | Meaning |
|---|---|---|
| `secret` | `%kernel.secret%` | The secret the keys of the HMAC-SHA-256 of the `ip`, `user`, `ip_route` and `token` keys are derived from, one per strategy, by HKDF-SHA256 under `phil_rate_limit.client_ip_key`, `phil_rate_limit.user_key`, `phil_rate_limit.ip_route_key` and `phil_rate_limit.token_key`. |
| `headers` | `draft` | `draft` writes `RateLimit-Policy` and `RateLimit`; `legacy` writes `RateLimit-Limit`, `RateLimit-Remaining` and `RateLimit-Reset`; `both`; `none` keeps `Retry-After` alone. |
| `error_template` | `@PhilRateLimit/too_many_requests.html.twig` | The page of a refusal answered in HTML. |
| `cache_pool` | `cache.app` | The cache pool of every limiter that names neither a pool nor a storage. |
| `lock_factory` | `auto` | The lock factory of every limiter that names none: `auto` takes `lock.factory` when it is defined, as FrameworkBundle does; `null` reserves without a lock. |
| `single_server` | `false` | Accepts a pool or a storage local to the server in the `prod` environment. |
| `network.enabled` | `false` | The `ip` keys of the client's network rather than its host. |
| `network.ipv4_prefix`, `network.ipv6_prefix` | `24`, `48` | The prefixes kept. |
| `limiters` | `{}` | The limiters, by name: 1 to 64 letters, digits, `_`, `.` and `-`. |
| `forms` | `{}` | The rules of forms by form name. |
| `ban.enabled` | `false` | The progressive ban. |
| `ban.penalty` | `null` | The limiter that counts the refusals of a key; required with the ban. |
| `ban.duration` | `1 hour` | How long a ban lasts: a relative time PHP reads, of a second or more. |
| `ban.cache_pool` | `null` | The cache pool of the bans; the bundle's `cache_pool` when null. |
| `abuse.enabled` | `true` | The common channel of abuse: see [Abuse](abuse.md). |
| `abuse.window` | `1 minute` | How long a report already logged stays out of the log: a relative time PHP reads, of a second or more. |
| `abuse.cache_pool` | `null` | The cache pool of the reports logged lately; the bundle's `cache_pool` when null, and none when that pool is not defined. |
| `abuse.ipv4_prefix`, `abuse.ipv6_prefix` | `24`, `48` | The bits of the client's address kept in a report. |

## Login forms

A login form is limited with Symfony's `login_throttling`, not with this bundle: it counts each attempt before the
password is checked, so a wrong password and a right one weigh the same, and it groups IPv6 addresses by /64, so one
host cannot spread its attempts over its own network.

```yaml
# config/packages/security.yaml
security:
    firewalls:
        main:
            login_throttling:
                max_attempts: 5
                interval: '15 minutes'
```

The bundle limits everything else: the APIs, the other forms — password reset, contact, sign-up —, and the controllers
and routes declared with Symfony's `#[RateLimit]` or `_rate_limit`.

## A limiter

| Option | Meaning |
|---|---|
| `policy` | `fixed_window`, `sliding_window`, `token_bucket`, `compound` or `no_limit`; exactly one of `policy` and `service`. |
| `service` | The id of a `RateLimiterFactoryInterface` service, such as a limiter of the `rate_limiter` configuration. |
| `limit` | The hits a window allows, or the size of a bucket; required but for `no_limit`, `compound` and `service`. |
| `interval` | A window's length, as `symfony/rate-limiter` reads it: `'1 minute'`, `'15 minutes'`, `'1 month'`. |
| `rate.interval`, `rate.amount` | A token bucket's refill: `amount` tokens each `interval`. |
| `anchor_at` | A fixed window aligned on the calendar from that moment. |
| `limiters` | The limiters a compound counts, each a policy or a service declared beside it, never a compound. |
| `key` | The key strategy of a rule that names none, `ip` by default. |
| `amount` | What a rule that names none consumes, `1` by default, never more than `limit`. |
| `cache_pool`, `storage`, `lock_factory` | This limiter's own pool, storage service or lock factory. |
| `observe` | `true` counts and reports without refusing: see [Observing a limit](#observing-a-limit). `false` by default. |
| `on_store_failure` | What the limiter does when its storage fails: `auto`, `deny` or `allow`; see [When the storage fails](#when-the-storage-fails). `auto` by default. |

Every limiter is built once when the container is built: a missing limit, an interval `symfony/rate-limiter` cannot
read, an anchor on another policy, a compound of nothing or of an unknown limiter fails the build with the path of the
option.

## Observing a limit

A limiter in observation counts every request as any other, in the same store, but never refuses one. When it would
have refused, the request goes on, and the bundle:

- dispatches `Application\Event\RateLimitObserved`, with the limiter, the hashed key, the decision, the route and the
  form, as `RateLimitExceeded` carries them;
- logs a warning, `The rate limit "{limiter}" in observation would have refused a request.`, on the `rate_limit`
  channel of Monolog, with the limiter, the route, the form, the limit and the seconds of the wait — never the key.

Its decision is left out of the response's headers, since the request was not limited. A limit is observed first to
measure it on real traffic, then enforced by removing `observe`:

```yaml
phil_rate_limit:
    limiters:
        search: { policy: sliding_window, limit: 30, interval: '1 minute', observe: true }
```

A limiter of another package or of the application observes with `observe: true` in its tag. Beside an enforced limiter,
an observed one never stops the request; the enforced one still refuses it.

## Banning a key refused too often

A 429 slows a client down; it does not stop one that keeps asking. With the ban, each refusal of a limiter of the
bundle — on a route, a controller's `#[RateLimit]` or a form — consumes on the penalty limiter for the request's key.
When the penalty limiter refuses, the key is banned for `duration`: every request of the key is answered 429 on
`kernel.request`, after the router and before the firewall, with the seconds left as `Retry-After` and no `RateLimit`
headers. A banned request authenticates nothing, reaches no controller and counts on no limiter.

```yaml
phil_rate_limit:
    limiters:
        penalty: { policy: fixed_window, limit: 10, interval: '1 hour' }
    ban: { enabled: true, penalty: penalty, duration: '1 hour' }
```

Ten refusals in an hour, then an hour without an answer. The penalty limiter is a limiter like any other, with its
policy, store and lock. Its key strategy is the key banned: `ip` by default, `ip_route` to ban a client from one route,
or a `KeyResolver` service that needs no user. The build refuses `user` and `user_or_ip`: the firewall has not yet found
the user when a ban is checked. A ban dispatches `Application\Event\KeyBanned`, with the penalty limiter, the hashed
key, the seconds and the route, and logs a warning on the `rate_limit` channel, never with the key. The ban and each
request it refuses also go to the [common channel of abuse](abuse.md).

A penalty limiter with `observe: true` bans nothing: it logs the ban it would have made, to measure the limit first. The
bans live in `ban.cache_pool`, held to a store shared by the servers like the limiters. The refusals of the framework's
own limiters, outside the bundle, are no penalty.

When the storage of the penalty limiter or of the bans fails, the refusal being answered keeps its 429 and is not
counted. A ban that cannot be read refuses the request with a 503 or lets it through, as the penalty limiter's
`on_store_failure` says: see [When the storage fails](#when-the-storage-fails).

## A store shared by the servers

In the `prod` environment, the build fails on a limiter that counts in a store each server keeps for itself: its pool
ends on the filesystem, APCu, array or system adapter of `symfony/cache`, or its storage is `InMemoryStorage` or a
`CacheStorage` given such a pool. A client could otherwise spend the whole limit on each server. The check is the guard
of `phil/rate-limit`, which the bundle requires. `cache.app` is on the filesystem by default: give it a shared
adapter, or name a pool that has one.

```yaml
phil_rate_limit:
    single_server: true
```

`single_server: true` says the application runs on one server, and turns the check off. A limiter of the `no_limit`
policy counts nothing and is not checked. A factory named by `service` belongs to the application.

## When the storage fails

A limiter counts in a storage — Redis, a database, a cache pool — and takes a lock. When the storage or the lock fails
and throws a `RuntimeException` (a `RedisException`, a `PDOException`, the `StoreUnavailable` of a cache pool, the
`LockAcquiringException` of a lock store that cannot be reached), the limiter cannot count, and `on_store_failure` says
what it does:

| Value | A read (`GET`, `HEAD`, `OPTIONS`) | A form's submission, a request of another method |
|---|---|---|
| `auto` (default) | Goes through, uncounted | Refused |
| `deny` | Refused | Refused |
| `allow` | Goes through, uncounted | Goes through, uncounted |

`auto` refuses what letting through uncounted would open — a payment, a sign-up, a message, a login by form — and lets
the reads through, so that the site does not go down with its storage. A limiter that guards a costly read, such as a
search or an export, is better `deny`; one that guards a write nobody abuses, `allow`:

```yaml
phil_rate_limit:
    limiters:
        payments: { policy: fixed_window, limit: 5, interval: '1 minute' }                       # auto: refused
        export: { policy: fixed_window, limit: 3, interval: '1 hour', on_store_failure: deny }
        catalog: { policy: sliding_window, limit: 300, interval: '1 minute', on_store_failure: allow }
```

A refusal answers `503 Service Unavailable` with `Retry-After: 60` and no rate-limit header, never a 429: the client did
nothing wrong. A form shows an error that says so. A request let through counts on no limiter and adds no header, and a
limiter in observation lets every request through. Either way, the bundle dispatches
`Application\Event\RateLimitStoreFailed`, with the limiter, whether it refused, the route and the form, and logs an
error on the `rate_limit` channel with the failure as its `exception` — never the key. Alert on it: a limit that cannot
count protects nothing.

An HTTP exception a limiter of your own throws is no failure of its storage, but its answer to a request it cannot count
— a malformed header, a body too large: it reaches the client with its own status, whatever `on_store_failure` says,
unless the limiter is in observation.

A pool of `symfony/cache` does not throw when its server is down: it logs the error on the `cache` channel and answers as
if the key were new. The bundle counts in it through the `StrictCacheStorage` of `phil/rate-limit`, which throws when the
pool did not save the count, so that the setting applies. A `storage` of your own throws by itself; Symfony's
`CacheStorage`, named there, would let every request through. One failure stays unseen: a pool that cannot read a count,
then saves the new one, starts it afresh.
