# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/rate-limit-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.2-alpha.

### Fixed

- A delay of one second reads `1 second`, not `1 seconds`, in the four messages and in both languages. The error of a
  form gives the number of seconds as its plural.

## 0.4.1-alpha - 2026-12-29

### Fixed

- The answer to a refusal, a problem in JSON or the page, carries `Vary: Accept`, beside the `Vary` of the exception, so
  that a cache keeps the two forms apart.

## 0.4.0-alpha - 2026-12-26

### Changed

- **Breaking**: a request refused because the storage of its limiter failed is answered `503 Service Unavailable` with
  `Retry-After: 60`, where it was answered 429: the client did nothing wrong. `RateLimitEnforcer` then throws
  `RateLimitUnavailable`, a `ServiceUnavailableHttpException`, instead of `TooManyRequests`: code that catches the latter
  to handle an outage catches both. A form gets an error of its own, `This form cannot be received for now.`
- A cache pool that fails is a storage that fails: the limiters count in the `StrictCacheStorage` of `phil/rate-limit`,
  so that `on_store_failure` applies when the server of a pool of `symfony/cache` is down, where every request went
  through. The counts start afresh once at the upgrade.
- The progressive ban follows the same rule: a refusal that cannot be counted against its key keeps its 429, and a ban
  that cannot be read refuses the request or lets it through as the penalty limiter's `on_store_failure` says, where the
  exception reached the visitor. `BanList` throws a `RuntimeException` when it cannot read or keep a ban.
- The page of a refusal also receives `status`, 429 or 503.
- Requires `phil/rate-limit` 0.2.0-alpha.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- A limiter in observation lets the request through when its storage fails, as it does for any refusal.
- An HTTP exception thrown by a limiter — the 400 of a malformed `Idempotency-Key`, a 413 — was taken for a failure of its
  storage: another status was answered, and with `on_store_failure: allow` the request went through uncounted. It now
  reaches the client as it is, unless the limiter is in observation.
- A cache pool that throws under the reports of abuse no longer turns a refusal into a 500: the refusal keeps its 429, or
  its ban, and the report is logged. The adapters of `symfony/cache` log their failures instead of throwing them:
  other pools were affected.

## 0.3.3-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.3.2-alpha - 2026-12-18

### Security

- Refuses `symfony/form` and `symfony/security-core` before 8.2.2 when installed: the package runs them when the
  application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `phil/rate-limit` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.

## 0.3.0-alpha - 2026-12-11

### Added

- The progressive ban, `ban` in the configuration: each refusal consumes on a penalty limiter for the request's key, and
  the key it refuses is banned for `duration`, its requests answered 429 before the firewall with the seconds left as
  `Retry-After`. A ban dispatches `KeyBanned` and logs a warning; a penalty limiter in observation only logs. The bans
  live in a cache pool through the `BanList` port. Needs `psr/cache`.
- `RateLimitEnforcer::bounded()`: a key as a limiter receives it, hashed past 200 bytes.
- The common channel of abuse, `abuse` in the configuration and on by default: `AbuseReporter` dispatches
  `AbuseDetected` for each report and logs it as a warning on the `abuse` channel, once per kind, client and route
  each `window` (one minute), the client as its network with `phil/ip-anonymizer` (/24 and /48), never its address.
  A refusal, a ban and each request a ban refuses report to it; other packages report through the service. The
  reports logged lately live in a cache pool through the `AbuseMemory` port, the network comes from the
  `ClientAnonymizer` port. phil/spam-protection-bundle, phil/standard-webhooks-bundle and
  phil/identity-provider-bundle report to it too.
- `on_store_failure` on each limiter: what it does when its storage fails — Redis or the database unreachable, a lock
  that cannot be taken, any `RuntimeException` of the limiter. `auto`, the default, refuses a form's submission and a
  request of an unsafe method (a payment, a sign-up) and lets a read through uncounted; `deny` refuses all, `allow`
  lets all through. A refusal answers 429 with `Retry-After: 60` and no rate-limit header, a form shows its error. Each
  failure dispatches `RateLimitStoreFailed` and logs an error naming the limiter, the route and the form.
- The `token` key strategy: `token:` and the HMAC-SHA-256 of the bearer token of `Authorization`, under the bundle's
  secret, its case kept; no key without a bearer token.

### Changed

- The network keys, `network` in the configuration, keep /24 in IPv4 and /48 in IPv6 by default instead of /32 and
  /64: the defaults of `phil/ip-anonymizer`, and the networks a report of abuse names, so that a banned key is the
  network the operator sees.
- The alias of the `main` branch is `0.3.x-dev`, the minor version these changes open, so that the packages that
  require 0.3 install beside the main branch.

## 0.2.1-alpha - 2026-12-01

### Changed

- `RateLimitEnforcer::rateLimitOf()` given no clock counts the moments of the decision from the global clock of
  `symfony/clock`, `Clock::get()`, which `ClockSensitiveTrait::mockTime()` freezes in a test. Requires `symfony/clock`
  8.2.

## 0.2.0-alpha - 2026-11-29

Controllers carry Symfony's own `#[RateLimit]`, which names the bundle's limiters.

### Upgrading

1. Replace `use Phil\RateLimitBundle\Domain\Attribute\RateLimit;` by
   `use Symfony\Component\HttpKernel\Attribute\RateLimit;` on the controllers, and rename the `amount:` argument of
   each attribute `tokens:`. The `key:` argument keeps naming a key strategy: `ip`, `user`, `user_or_ip`, `ip_route` or a
   `KeyResolver` service id.
2. Keep the framework's `rate_limiter` enabled, as it is by default: its listener applies the attribute.
3. Rename a limiter of `phil_rate_limit.limiters` that shares its name with a limiter of the framework's `rate_limiter`
   configuration: the build refuses two limiters of one name.
4. In code, replace `new RateLimit(...)` given to `RateLimitEnforcer::enforce()` or to a form's `rate_limit` option by
   `new Phil\RateLimitBundle\Domain\ValueObject\Rule(...)`, whose arguments are the same.
5. A listener of every refusal may listen to Symfony's `RateLimitExceededEvent`, which the bundle now dispatches too; a
   listener of both events hears each refusal of the bundle twice.

### Added

- `Infrastructure\RateLimiter\AttributeLimiterFactory`, one for each limiter of the bundle and of other packages,
  tagged `rate_limiter` with its name, so that Symfony's `#[RateLimit]` names it; `AttributeLimiter`, the limiter of one
  key it creates, which consumes and neither reserves nor resets.
- `Infrastructure\RateLimiter\AttributeLimits`: the key Symfony's attribute computes turned into a key of the bundle —
  Symfony's default key into the limiter's own strategy, the name of a strategy into that strategy, any other value into
  `key:` and its HMAC-SHA-256 under a key derived from the secret (`USAGE` `phil_rate_limit.attribute_key`) —, consumed
  through the enforcer, so that the attribute keeps the observation, the events, the headers and the responder of the
  bundle, and hands its `RateLimit` argument the decision.
- `RateLimitEnforcer::keyOf()`, `consume()`, `remember()` and `rateLimitOf()`: the key of a strategy, one consumption
  for a key already hashed, the tightest accepted decision kept on the request for the headers, and a decision as the
  `RateLimit` of `symfony/rate-limiter`; `RateLimitEnforcer::DECISION_ATTRIBUTE`; an optional PSR-20 clock.
- `KeyResolvers::has()`.
- The documentation of Symfony's attribute on the bundle's limiters, and of the order of the limits beside the
  resolution of the arguments and `#[IsGranted]`.
- The benchmark of one consumption of Symfony's attribute.

### Changed

- `Domain\Attribute\RateLimit` is now `Domain\ValueObject\Rule`, a plain value of the route default and of the form
  option, no longer an attribute; `RateLimitRules` reads it.
- A refusal also dispatches Symfony's `RateLimitExceededEvent`, after `RateLimitExceeded`, with the hashed key.
- The route default is counted before the attributes, on `kernel.controller` before Symfony's attribute listener, and
  its request attribute `_rate_limit`, the name under which Symfony's listener keeps what it consumed, is removed once
  read, on every request.
- The response carries the headers of the tightest limiter of the route default and of the attributes; a `429` keeps
  those of the limiter that refused, and a sub-request's response gets none.
- `TooManyRequestsResponder` also answers a refusal of Symfony's attribute on a limiter of the framework's
  configuration, with its `Retry-After`.
- `RateLimitCacheWarmer` checks the limiter of each Symfony `#[RateLimit]` among those tagged `rate_limiter`, and stops
  the build on a controller that carries the attribute when the framework's `rate_limiter` is disabled.
- `LimitersPass` fails the build on a limiter of the bundle that shares its name with one of the framework's
  configuration.

### Removed

- `Domain\Attribute\RateLimit`: Symfony's `Symfony\Component\HttpKernel\Attribute\RateLimit` takes its place.

## 0.1.3-alpha - 2026-11-25

### Changed

- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31,
  `symfony/polyfill-intl-normalizer` 1.43, `symfony/polyfill-mbstring` 1.43, `symfony/translation-contracts` 3.8).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Security

- The keys of the counts were the HMAC of the address or of the user under the secret itself, `%kernel.secret%` by
  default, the same hash other bundles kept for the same address. `ClientIpKey`, `IpRouteKey` and `UserKey` derive
  their keys by HKDF-SHA256 under `phil_rate_limit.client_ip_key`, `phil_rate_limit.ip_route_key` and
  `phil_rate_limit.user_key` (`USAGE` of each). The counts start again at the update.

## 0.1.2-alpha - 2026-11-20

One person, or one client, counts once whatever the form of their identifier or of
their address.

### Added

- `IdentifierKey::normalize()`: the form of an identifier a key is built from — compatibility decomposition, case
  folding, combining marks, format and control characters removed, trimmed —, as Symfony's login throttling builds its
  own. It goes through `symfony/string`, now required, and gives the same key with the intl and mbstring extensions or
  with the polyfills of `symfony/string`, for every character Unicode 13.0 assigns; a test runs it on the polyfills.
- Tests of limiters that count one request together, on the limiters of `symfony/rate-limiter`: a compound limiter
  whose tighter part refuses, and several rules on one route, in either order.

### Changed

- The intl and mbstring extensions are suggested, for speed; `symfony/string` joins the requirements.
- The functional tests keep their compiled container in a directory of their own checkout and environment, and boot the
  kernels that must fail on an empty cache; `symfony/filesystem` joins the development requirements.

### Security

- The `user` strategy hashed the identifier as the user provider gave it: `Ada` and `ada`, an accented letter written
  composed or decomposed, or an identifier with a zero-width space counted apart. It is normalized by `IdentifierKey`
  first.
- An IPv4-mapped IPv6 address, `::ffff:203.0.113.7`, counted apart from `203.0.113.7`: the `ip`, `user_or_ip` and
  `ip_route` strategies read the IPv4 address it holds.

## 0.1.1-alpha - 2026-11-14

### Security

- `lock_factory` defaults to `auto`: each limiter reserves under `lock.factory` when it is defined, as FrameworkBundle
  does, so that two requests of one key that read the same state can no longer both pass a full limit. `null` keeps
  reserving without a lock; a named factory that is not defined still fails the container build.

### Changed

- Documentation: login forms are limited with Symfony's `security.firewalls.<name>.login_throttling`, which counts
  each attempt before the password is checked and groups IPv6 addresses by /64; the examples limit a password reset
  instead, and the bundle stays for the APIs, the other forms, the controllers and the routes.

## 0.1.0-alpha - 2026-11-12

### Added

- `Domain\Attribute\RateLimit`: a repeatable attribute of controller classes and actions naming a limiter, with an
  optional amount and key strategy, checked when it is built.
- `Domain\ValueObject\Decision`: what a limiter answered — accepted or refused, the limit, what is left, the seconds
  until the reset and until a refused request may pass, the window and the limiter's name —, and which of two decisions
  leaves less.
- `Domain\HeaderStyle`: the draft `RateLimit-Policy` and `RateLimit` fields, the legacy `RateLimit-Limit`,
  `RateLimit-Remaining` and `RateLimit-Reset`, both or none.
- `Domain\Exception\RateLimitException`, `InvalidRateLimit` and `UnknownLimiter`.
- `Application\Contract\Limiter`, `KeyResolver` and `AddressNormalizer`: the ports of the limiters, the key
  strategies and the normalization of the client's address.
- `Application\Limiters` and `KeyResolvers`: the limiters with their default key and amount and whether they only
  observe, and the key strategies, by name from service locators.
- `Application\RateLimitRules`: the route default `_rate_limit` and the form option `rate_limit` read as rules — a name,
  a map of `limiter`, `amount` and `key`, or a list of up to sixteen.
- `Application\RateLimitEnforcer`: the rules of a request consumed in order, a request without a key left uncounted,
  a form's submissions keyed apart, keys over 200 bytes replaced by their SHA-256, the first refusal dispatched and
  thrown, the tightest accepted decision returned; the refusal of a limiter in observation dispatched as
  `RateLimitObserved` and logged as a warning on the `rate_limit` channel, without the key, and the request let through.
- `Application\RateLimitHeaders`: the rate-limit headers of a decision in the configured style, none without a limit.
- `Application\Event\RateLimitExceeded`: the limiter, the hashed key, the decision, the route and the form of a
  refusal.
- `Application\Event\RateLimitObserved`: the same fields, for a refusal a limiter in observation did not enforce.
- `Application\Exception\TooManyRequests`: `429 Too Many Requests` with `Retry-After` and the rate-limit headers.
- `Infrastructure\Http\RateLimitListener`: the attributes of the class, then of the action, then the route default
  held before the controller runs, on main requests only, and the headers of the tightest limiter on the response.
- `Infrastructure\Http\TooManyRequestsResponder`: an RFC 9457 problem as `application/problem+json` to a request whose
  format or first acceptable type is JSON, the Twig page `@PhilRateLimit/too_many_requests.html.twig` to the others,
  Symfony's error page without Twig; the words translated in the `phil_rate_limit` domain.
- `Infrastructure\Key\ClientIpKey`, `UserKey`, `UserOrIpKey` and `IpRouteKey`: the `ip`, `user`, `user_or_ip` and
  `ip_route` strategies, each an HMAC-SHA-256 under the bundle's secret; an IPv6 address counts by its /64 unless a
  normalizer is given.
- `Infrastructure\IpAnonymizer\NetworkAddress`: the client's network rather than its host, with the truncation of
  phil/ip-anonymizer.
- `Infrastructure\RateLimiter\SymfonyLimiter`: a factory of symfony/rate-limiter as a limiter, the wait rounded up to
  the second, the reset from the limiter or the window, no header for `no_limit`.
- `Infrastructure\Form\RateLimitTypeExtension`: the submissions of a root form limited by its `rate_limit` option or
  the `forms` section, a refusal added as a translated form error.
- `PhilRateLimitBundle` and the `phil_rate_limit` configuration: the secret, the header style, the error template, the
  cache pool and lock factory, `single_server`, the network prefixes, the limiters — fixed window, sliding window,
  token bucket, compound, no limit or a factory service, with their key, amount, pool, storage, lock and `observe` —
  and the forms.
- `Infrastructure\DependencyInjection\RateLimitServices`: the services of the configuration, each limiter's options
  checked by building it once.
- `Infrastructure\DependencyInjection\LimitersPass`: the limiters tagged `phil_rate_limit.limiter`, with their `key`,
  `amount` and `observe`, and the strategies
  tagged `phil_rate_limit.key_resolver` collected; the build failed on a missing cache pool, storage or lock factory, two
  limiters of one name, a key strategy or a form limiter nothing declares.
- The guard of `phil/rate-limit`, required: the build failed in `prod` on a pool or a storage local to each server,
  a `CacheStorage` followed to its pool, unless `single_server` says the application runs on one.
- `Infrastructure\Http\RateLimitCacheWarmer`: the `_rate_limit` default and the `#[RateLimit]` attributes of every route
  checked when the container is built, an unknown limiter or key strategy stopping the build.
- The template `too_many_requests.html.twig` and the English and French translations.
- The documentation in `doc/`, one file per topic, indexed by the README.
- The benchmark of the listener's overhead.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
