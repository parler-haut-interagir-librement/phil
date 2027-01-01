# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/circuit-breaker-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.5-alpha.

### Changed

- The development requirements accept `phil/monitoring-bundle` 0.7, the minor version its main branch opens, as well
  as 0.6.

## 0.3.4-alpha - 2026-12-26

### Changed

- Accepts `phil/rate-limit` 0.2, the minor version its main branch opens, as well as 0.1.3.
- The development requirements accept `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements accept `phil/monitoring-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

## 0.3.3-alpha - 2026-12-22

### Changed

- The development requirements take `phil/monitoring-bundle` 0.5, the minor version published on 2026-12-18, and no
  earlier one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.3.2-alpha - 2026-12-18

### Security

- Refuses `symfony/http-client` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-client` `CVE-2026-151740` (high), `CVE-2026-149624`, `CVE-2026-149625`,
  `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` and `CVE-2026-149626`.
- Requires `phil/rate-limit` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.1-alpha - 2026-12-16

### Changed

- Accepts `phil/monitoring-bundle` 0.4, the minor version its main branch opens, as well as 0.3.

### Security

- Requires `symfony/http-foundation` and `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`.

## 0.3.0-alpha - 2026-12-11

### Added

- The breakers dispatch the changes of their circuits through the `event_dispatcher` service, when there is one.
- `CircuitTransitionLogger`: one line of log per change, on the `circuit_breaker` channel, a warning when a circuit
  opens and a notice when it turns half-open or closes.
- `CircuitsHealthCheck`, for `phil/monitoring-bundle`: degraded while a circuit is open or half-open, naming them, so
  that a fallback that runs for days is seen and alerted on. `integrations.monitoring` says `auto`, the default, `on`
  or `off`.

### Changed

- `phil/circuit-breaker-bundle` requires `psr/event-dispatcher` and `psr/log`.
- The alias of the `main` branch is `0.3.x-dev`, the minor version these changes open, so that the packages that
  require 0.3 install beside the main branch.
- Requires `phil/circuit-breaker` 0.2, whose `CircuitBreaker` dispatches the changes of its circuits.

## 0.2.1-alpha - 2026-12-08

### Changed

- The development requirements ask for the latest minor of each dependency (`symfony/http-client-contracts` 3.8).

### Security

- The message of `CircuitOpen` shows the URL of the request not sent by its origin alone, `/…` standing for its user
  information, path, query and fragment, where it showed the URL whole; a URL relative to the client's `base_uri` is
  `…`, the circuit naming the service.

## 0.2.0-alpha - 2026-11-20

In the prod environment, the circuit states must be shared by every server. See
[Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Added

- The `single_server` option: accepts a `cache_pool` local to the server in the prod environment, for an application on
  one server.
- `SharedStateGuard`, the compiler pass that refuses in the prod environment a `cache_pool` that stays on each server —
  the filesystem, APCu, array or system adapter of `symfony/cache`, `cache.app` by default —, as `StoreLocality` of
  phil/rate-limit tells, unless `single_server` is `true` or a `state_store` is named.

### Changed

- The bundle requires phil/rate-limit.
- A prod container with circuits, no `state_store` and a local `cache_pool` stops with a message naming the pool and the
  two ways out: each server counted its own failures and opened its own circuits.

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- The README, in English and in French, says what the package does, without the wording of its first drafts.
- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilCircuitBreakerBundle` and the `phil_circuit_breaker` configuration: the clock, the store of states, the cache
  pool of the default store, and the circuits, each with its policy — its slowness threshold and slow call rate
  included — and the HTTP client to put behind it.
- `ConfiguredCircuitBreakers`: the circuits of the configuration, read once at load time so that a bad key or policy
  fails the container build with its path.
- `CacheCircuitStateStore`: the states in a PSR-6 cache pool shared by the workers, under the prefix
  `phil_circuit_breaker.circuit.`, the slow calls of the window with the other counters; an entry the pool lost or
  holds in another shape reads as a closed circuit.
- `CircuitBreakingHttpClient` and `CircuitOpen`: an HTTP client behind its circuit, a request refused before it
  leaves while the circuit is open, a `5xx` or a transport error counted as a failure, any other answer as a success;
  each request measured up to its answer or its error — the transport's `total_time`, or the monotonic time since it
  was made —, its duration recorded with the outcome so that slow requests count.
- The overrides: the services tagged `phil_circuit_breaker.override` asked together by `CircuitOverrides`, a service
  implementing `CircuitOverride` tagged by autoconfiguration.
- The parameter `phil_circuit_breaker.circuit_keys`, the keys of the declared circuits.
- `CircuitBreakerDataCollector`, `CircuitsReport` and the profiler panel of the circuits: the state of each one at
  the end of the request, and how many are not closed.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
