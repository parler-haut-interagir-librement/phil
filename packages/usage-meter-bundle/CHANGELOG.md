# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/usage-meter-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.6-alpha.

### Security

- Requires `phil/usage-meter` 0.2, and no longer accepts the versions before it, where MySQL counted two accounts whose
  identifiers differ by case or accents on one counter. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-subscription-bundle` before 0.6: on MySQL and MariaDB, the subscription of `Ann` was found
  for `ann`. Run its migration on MySQL and MariaDB.

## 0.1.5-alpha - 2026-12-26

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- Requires `phil/usage-meter` 0.1.1-alpha; earlier versions are no longer accepted.

### Security

- A limiter with `idempotency_key` read the whole body of a request with an `Idempotency-Key` header before the quota was
  looked at, however long. The body is now read to `idempotency_max_body`, a setting of each limiter, 10 MiB by default
  and 64 MiB at most; a longer one is answered 413 and not counted (audit P-63).
- Requires `phil/safe-http` 0.5.1-alpha, and `phil/rate-limit-bundle` 0.4: with an earlier one, the 413 and the 400 of a
  malformed key were taken for a failure of the storage, and `on_store_failure: allow` let the request through uncounted.
- Refuses `phil/commerce-subscription-bundle` before 0.5.0-alpha when installed: the earlier versions moved a gift of
  several periods to a higher tier for the price of one.

## 0.1.4-alpha - 2026-12-22

### Changed

- The development requirements take `phil/commerce-subscription-bundle` 0.4, the minor version released with it, and no
  earlier one.

### Security

- Requires `phil/rate-limit-bundle` 0.3.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-16

### Changed

- The development requirements accept `phil/commerce-subscription-bundle` 0.3, the minor version of its main branch and
  no earlier one, so that the package installs on its own beside that bundle.
- Accepts `phil/rate-limit-bundle` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Requires `symfony/http-foundation` and `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`.
- Requires `phil/rate-limit-bundle` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-29

### Changed

- Requires `phil/rate-limit-bundle` 0.2: Symfony's `#[RateLimit]` names the limiters that count on meters, its
  `tokens` in place of `amount`, and the documentation follows.

## 0.1.1-alpha - 2026-11-25

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4).

### Security

- The key an idempotent request is kept under was the HMAC under the secret itself, `%kernel.secret%` by default,
  which other bundles keyed their own hashes with. `MeterLimiter` derives its key by HKDF-SHA256 under
  `phil_usage_meter.meter_limiter` (`MeterLimiter::USAGE`); an empty secret keeps an empty key. A request repeated
  across the update is counted again.

## 0.1.0-alpha - 2026-11-20

### Added

- `PhilUsageMeterBundle` and the `phil_usage_meter` configuration: the store, the DBAL connection and table names,
  the clock, the limit providers, the subscription features and their prefix, the anchor provider, the meters, the
  rate limiters and the secret of the idempotency keys' hashes.
- `ConfiguredMeters`: the meters of the configuration — a limit and exactly one of a calendar period in a time zone,
  a rolling window in buckets, or a billing cycle from an anchor — built once at load time so that a bad meter fails
  the container build.
- `UsageMeterServices`: the `Meters`, `UsageStore` and public `UsageMeter` services; the DBAL store with
  `UsageSchemaListener` on the connection's `postGenerateSchema` event, the in-memory store, or the application's;
  the limit providers in a `LimitChain`, with `FeatureLimits::fromSubscriptions()` last when the subscription features
  are on; and a check that every rate limiter counts on a declared meter.
- `MeterLimiter`: a limiter of `phil/rate-limit-bundle`, tagged `phil_rate_limit.limiter` with its name, key strategy
  and amount, one per entry of `rate_limiters`, that counts each request on its meter for the request's key, so that the
  subject's limits and the meter's period apply; refused with the meter's limit and the seconds until its window frees
  some use; with `idempotency_key`, a POST, PUT, PATCH or DELETE request counted once per `Idempotency-Key` header, the
  key kept as an HMAC of the limiter, the method, the URI, the body and the value, a malformed header answered
  `400 Bad Request`; the container build failed when rate limiters are declared without `PhilRateLimitBundle`.
- `PurgeUsageCommand`, `phil:usage-meter:purge`: the counters and keys no window counts any more forgotten.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_usage_meter.yaml`, the counters
  on the `default` DBAL connection, without meters.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
