# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## Ports written by the application or another package

### `Limiter`

`Phil\RateLimitBundle\Application\Contract\Limiter` — a limiter the rules name. Register it tagged
`phil_rate_limit.limiter` with `name`, and optionally `key`, `amount` and `observe`, a boolean that reports its refusals
without enforcing them.

| Method | Contract |
|---|---|
| `consume(string $key, int $amount, Request $request): Decision` | Consumes and decides; keeps its state in its storage, never in the service; an HTTP exception it throws is the answer to a request it cannot count, any other `RuntimeException` a [failure of its storage](configuration.md#when-the-storage-fails) |

```yaml
services:
    app.quota_limiter:
        class: App\RateLimit\QuotaLimiter
        tags: [{ name: phil_rate_limit.limiter, key: user, amount: 1 }]
```

The name is 1 to 64 letters, digits, `_`, `.` and `-`; two limiters of one name, a tag without a name, an amount below
one or a class that does not implement the interface fail the build.

### `KeyResolver`

`Phil\RateLimitBundle\Application\Contract\KeyResolver` — who a request counts for. Autoconfigured services are
strategies under their id; a tag `phil_rate_limit.key_resolver` with `strategy` gives a shorter name.

| Method | Contract |
|---|---|
| `keyOf(Request $request): ?string` | A key, 1 to 200 bytes, hashed when it identifies a person; `null` leaves the request uncounted |

### `AddressNormalizer`

`Phil\RateLimitBundle\Application\Contract\AddressNormalizer` — the address hashed by the `ip` key. Replace the
service `phil_rate_limit.network_address`, or decorate `phil_rate_limit.key.ip`.

| Method | Contract |
|---|---|
| `normalize(string $address): string` | The text hashed in place of the address |

### `BanList`

`Phil\RateLimitBundle\Application\Contract\BanList` — the keys banned for a while. Replace the service
`phil_rate_limit.ban_list` to keep the bans elsewhere than in a cache pool.

| Method | Contract |
|---|---|
| `secondsLeft(string $key): int` | The seconds left on the key's ban, `0` when it is not banned; a `RuntimeException` when the ban cannot be read |
| `ban(string $key, int $seconds): void` | Bans the key from now, replacing a ban already running; a `RuntimeException` when it cannot be kept |

### `ClientAnonymizer`

`Phil\RateLimitBundle\Application\Contract\ClientAnonymizer` — what the client's address becomes in a report of
abuse. Replace the service `phil_rate_limit.abuse.client` to keep another form of the address, never the address.

| Method | Contract |
|---|---|
| `anonymize(string $address): ?string` | The network of the address, `null` when the text is not an address |

### `AbuseMemory`

`Phil\RateLimitBundle\Application\Contract\AbuseMemory` — the reports logged lately. Replace the service
`phil_rate_limit.abuse.memory` to keep them elsewhere than in a cache pool. While it throws, every report is logged.

| Method | Contract |
|---|---|
| `isNew(string $fingerprint, int $seconds): bool` | Whether the fingerprint is new for the window, remembered for `$seconds` when it is |

## Services

| Service | Role |
|---|---|
| `Phil\RateLimitBundle\Application\RateLimitEnforcer` (public) | Holds a request to rules, from code that limits its own way |
| `phil_rate_limit.key.ip`, `.user`, `.user_or_ip`, `.ip_route` | The key strategies |
| `phil_rate_limit.limiter.<name>`, `phil_rate_limit.factory.<name>` | Each configured limiter and its factory |
| `phil_rate_limit.attribute.<name>` | Each limiter, tagged and other packages' alike, as Symfony's `#[RateLimit]` names it: a factory tagged `rate_limiter` |
| `Phil\RateLimitBundle\Infrastructure\RateLimiter\AttributeLimits` | What those factories consume through |
| `Phil\RateLimitBundle\Application\Banishment`, `phil_rate_limit.ban_list` | The progressive ban and its list, with `ban.enabled` |
| `Phil\RateLimitBundle\Application\AbuseReporter` | The common channel of abuse, which other packages report to, with `abuse.enabled` |

```php
$decision = $enforcer->enforce($request, [new Rule('exports', 5)]);
```

## Events

| Event | When |
|---|---|
| `Phil\RateLimitBundle\Application\Event\RateLimitExceeded` | A limiter refused a request or a submission, before it is answered |
| `Phil\RateLimitBundle\Application\Event\KeyBanned` | A key passed the penalty limit and is banned |
| `Phil\RateLimitBundle\Application\Event\AbuseDetected` | A package reported an abuse: every report, before the deduplication of the log |
| `Phil\RateLimitBundle\Application\Event\RateLimitObserved` | A limiter in observation would have refused a request or a submission, which goes on |
| `Symfony\Component\RateLimiter\Event\RateLimitExceededEvent` | Symfony's event of a refusal: dispatched by the bundle after `RateLimitExceeded` on its limiters, with the hashed key, and by Symfony's listener on the limiters of the framework's configuration, with the key as Symfony computed it |

## Templates and translations

| Item | Override |
|---|---|
| `@PhilRateLimit/too_many_requests.html.twig` | `templates/bundles/PhilRateLimitBundle/`, or `error_template` |
| The `phil_rate_limit` domain | `translations/phil_rate_limit.<locale>.yaml` |
