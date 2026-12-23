# Retries

A read that fails because the third party is busy or briefly unreachable may pass a moment later. With `Retries`, the
client sends it again by itself, within bounds:

```php
use Phil\SafeHttp\Retries;

$client = new SafeHttpClient(
    limits: new Limits(maxDuration: 10.0),
    retries: new Retries(max: 2, baseDelay: 0.2, maxDelay: 2.0),
);
```

| Field | Default | Bounds | Role |
|---|---|---|---|
| `max` | 0 | 0 to 2 | The attempts after the first; none by default |
| `baseDelay` | 0.2 | 0.001 to 30 seconds | The backoff before the first retry |
| `maxDelay` | 2.0 | `baseDelay` to 30 seconds | The longest backoff |

Values out of their bounds throw `InvalidLimits`. Two retries at most: more only pile up on a third party that already
struggles.

## What is sent again

- **The request:** `GET`, `HEAD`, `OPTIONS`, `PUT` or `DELETE`, the idempotent methods of RFC 9110, or a request of
  another method that carries an `Idempotency-Key` header, which the third party reads to answer a second request as it
  answered the first. A `POST` without one is never sent twice.
- **The failure:** an error of the transport (a connection refused or reset, the silence of the host), or an answer of
  `429 Too Many Requests`, `502 Bad Gateway`, `503 Service Unavailable` or `504 Gateway Timeout`. Any other answer is
  returned as it is, a `500` included. A refused address, a chain of redirects too long and headers past the limits
  are never retried.

A retry starts from the address that failed: after a redirect, the address it led to, still guarded.

## The wait

Before retry `n`, counted from 0, the client waits a random share of `min(maxDelay, baseDelay × 2ⁿ)`, the "full
jitter" of exponential backoff: clients that failed together do not all come back together. The `Retry-After` of a
`429` or a `503`, in seconds or as an HTTP date (the IMF-fixdate form, spaces and tabs around allowed), replaces that
draw; one of another answer, or one unreadable, is ignored.

Every wait counts against `maxDuration`, the whole duration of the read: a wait that would end past it ends the
retries, and the last answer, or the last error, is the one returned. A `Retry-After` of a minute on a read of ten
seconds is not waited.

The client waits through its `clock`, a clock of `symfony/clock` — `Clock::get()` by default —, which also dates a
`Retry-After` given as a date. In a test, a `MockClock` waits without sleeping and shows how long the client waited;
a `Randomizer` of a fixed engine, given as `random`, makes the draw known.

## Behind a circuit breaker

Give the client of `phil/circuit-breaker-bundle` to `SafeHttpClient` as its transport: each attempt, the first and each
retry, is then a call of the circuit, since each one reaches the third party. A circuit may open in the middle of the
retries; the next attempt is refused before it leaves, and the read ends with `FetchFailed`. Set `minimum_calls` with
the retries in mind: a read retried twice counts three calls.

A breaker asked before the call to `SafeHttpClient`, its outcome recorded after, would count one call for the three
attempts, and see a third party that fails every other time as a healthy one.
