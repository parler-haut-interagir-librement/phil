# Abuse

Each package that stops a client keeps its own log: a 429 here, a robot verdict there, a spam check failed elsewhere. The
common channel of abuse gathers them, so that an operator sees an attack in one place and an alert listens to one
channel.

## What reports to it

| Kind | Reported by | Details |
|---|---|---|
| `rate_limit.refused` | A limiter of the bundle refused a request or a submission | `limiter`, `form` |
| `rate_limit.banned` | The progressive ban banned a key | `limiter`, `seconds` |
| `rate_limit.ban_refused` | A request of a banned key was refused before the firewall | `limiter`, `retry_after` |
| `bot_detection.robot_verdict` | phil/bot-detection-bundle's `VerdictHandler`, given the reporter, handled a robot verdict | none, and no client nor route |
| `spam_protection.refused` | phil/spam-protection-bundle refused a form submission | `scope`, `signals`, `score` |
| `standard_webhooks.too_large` | phil/standard-webhooks-bundle refused a delivery larger than its limit | none |
| `standard_webhooks.malformed` | phil/standard-webhooks-bundle refused a malformed delivery | none |
| `standard_webhooks.rejected` | phil/standard-webhooks-bundle refused a delivery it could not verify | `reason` |
| `identity_provider.sign_in_failed` | phil/identity-provider-bundle counted a failed sign-in to a known account | `failures` |
| `identity_provider.account_locked` | phil/identity-provider-bundle locked an account after its failed sign-ins | none |
| `identity_provider.token_reuse` | phil/identity-provider-bundle saw a refresh token used twice | none |
| `identity_provider.login_throttled` | The `login_throttling` of a firewall refused a sign-in | `firewall` |
| `identity_provider.registration_limited` | phil/identity-provider-bundle refused a registration by its limits | none |

A limiter in observation and a penalty limiter in observation report nothing: they refuse nothing.

## What a report holds

Each report is dispatched as `Phil\RateLimitBundle\Application\Event\AbuseDetected` and logged as a warning,
`Abuse detected: {kind}.`, on the `abuse` channel of Monolog, with:

- `kind`, as above;
- `client`, the network of the client's address — `203.0.113.0` for `203.0.113.7`, `2001:db8:1::` for an IPv6
  address — with phil/ip-anonymizer, and `null` without it: the address itself is never kept;
- `route`, the name of the request's route;
- the details of the kind, never a personal datum.

The address is the one `Request::getClientIp()` gives, so behind a proxy it depends on `framework.trusted_proxies`.

## One line per window

The event is dispatched for every report. The log keeps one line per kind, client and route each `window`, one minute by
default: a client that floods a route makes one line a minute, and an alert behind the channel fires once. The reports
logged lately live in the bundle's cache pool, or `abuse.cache_pool`; without a pool, every report is logged. So is it
while the pool throws: a report that cannot be read or kept never changes the answer to the visitor. The pool need not
be shared by the servers: a local one logs a report once per server.

```yaml
phil_rate_limit:
    abuse: { window: '5 minutes', ipv4_prefix: 24, ipv6_prefix: 48 }
```

`abuse: false` turns the channel off.

## An alert on the channel

The channel is a Monolog channel like any other. A handler that sends the warnings of `abuse` to a chat room needs no
deduplication of its own:

```yaml
# config/packages/monolog.yaml
monolog:
    handlers:
        abuse:
            type: slack_webhook
            webhook_url: '%env(SLACK_ABUSE_WEBHOOK)%'
            channels: [abuse]
            level: warning
```

## Reporting from another package

`Phil\RateLimitBundle\Application\AbuseReporter` is a service. A package or the application reports an abuse with its
kind, the request when there is one, and its details:

```php
$reporter->report('spam_protection.honeypot', $request, ['scope' => 'contact']);
```

The kind is `<package>.<what>`, in lower case. A report made without a request has no client and no route.
