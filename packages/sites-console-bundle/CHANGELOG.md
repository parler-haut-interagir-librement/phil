# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/sites-console-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- The development requirements accept `phil/monitoring-bundle` 0.7, the minor version its main branch opens, as well
  as 0.6.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).
On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, a query of the application for what the account `ann` did no longer finds, exports or erases
  what `Ann` did, and two public keys that differ by case are no longer taken for one: these columns set no collation,
  so that they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.

## 0.1.6-alpha - 2026-12-26

### Changed

- The tables of the console write plain rows and cells, without the classes `isTable…` that `phil/ux-css` 0.9 no longer
  has.
- The development requirements accept `phil/monitoring-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

## 0.1.5-alpha - 2026-12-22

### Changed

- The development requirements take `phil/monitoring-bundle` 0.5, the minor version published on 2026-12-18, and no
  earlier one.
- The test kernel draws with the UX kit of its own checkout: it read the one of the main checkout first, so that the
  tests run in a worktree proved another version of the kit.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.

## 0.1.3-alpha - 2026-12-16

### Changed

- Accepts `phil/monitoring-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/security-core` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.
- Requires `phil/idempotency` 0.3.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-27

### Added

- `PhilSitesConsoleBundle` and its configuration `phil_sites_console`: the clock, the console — key, store, entity
  manager, HTTP client, time limits, watched packages, expected versions, retention, roles, layout, kit
  subdirectory, next key — and the agent — site, keys, next console key, lock file, reported packages, allowed setting
  keys, applier, runner, health, cache pool, key pool, lock factory, clock skew.
- The signed protocol: `SigningKey` and `VerifyingKey` on Ed25519, `Protocol` with its headers, actions, signed
  request and response messages and nonces, and `Base64Url`.
- The rotation of the console key without cutting any site off: `ConsoleKeys`, the current and next console keys an
  agent accepts; `ConsoleKeyRing` on the port `ConsoleKeyStore`, with `CacheConsoleKeyStore` and
  `InMemoryConsoleKeyStore`, where the configured keys win once they change and a change the store did not keep fails
  the rotation with `StateNotKept`, read back after each write, so that a retired key is never reported retired while
  still trusted; the action `keys` with `KeyRequest`,
  staging a key by the current key and retiring one by the key that remains, once per identifier; and on the console
  `KeyRotation` with its Doctrine and memory stores, `ConsoleSigning`, which switches to the next key once every site
  holds it, and `KeyRotations`, which stops at the first failure, journals each step and resumes, with the fuzz target
  `key-request`.
- The documents of the protocol read with bounds by `Json` and `Fields`: `StatusDocument` with `HealthSummary` and
  `CheckState`, `Settings` and `ConfigurationRequest`, `UpdateRequest`, `Outcome`, with the fuzz target
  `status-document`.
- The agent: `RequestVerifier` — site, date window, nonce, signature by either accepted console key, replay — and
  `AgentEndpoints` — status, pushed settings through `ConfigurationApplier` with an allow-list of keys, updates through
  `UpdateRunner`, console keys, each once per identifier through `phil/idempotency` —, served by `AgentController` and
  the routes of `config/routes/agent.php`, which read the body to one byte past 64 KiB and no further before the
  signature, whatever `Content-Length` says, and answer `503` when a nonce cannot be kept.
- `LockFilePackages`, the versions of `composer.lock`, with the fuzz target `composer-lock`; `MonitoringSiteHealth`,
  the health from `phil/monitoring-bundle`, chosen by `MonitoringPass`, and `UnknownSiteHealth`; `CacheNonceStore`, which checks and
  writes each nonce under a lock of the Symfony Lock component, so that a nonce passes once even on two servers at the
  same time, and fails when the pool does not save it.
- The console: the models `Site`, `Snapshot`, `ConfigurationPush`, `UpdatePlan` and `JournalEntry`, their Doctrine and
  memory stores, `AgentUrl` read by `phil/url`, `Packages` for names, versions and patterns.
- `SiteRegistry`, `Puller`, `Fleet` with `SiteOverview` and `VersionMatrix`, `AlertRules` and the event
  `SiteAlertRaised`, `ConfigurationPushes`, `UpdatePlans` in batches that stop at the first failure, and `Journal`.
- `HttpAgentClient`, which signs each request, follows no redirect, bounds the time and the size of the answer and
  verifies its signature.
- The screens of `ConsoleController` and `config/routes/console.php` — dashboard, site, versions, journal, pushes,
  update plans —, drawn with the recipes `badge`, `button`, `card` and `table` of the kit, in English and French, with
  roles from the user's token and a CSRF token on every action.
- The commands `phil:sites-console:keys`, `keys:rotate`, `site:add`, `site:remove`, `pull`, `push`, `update:plan`,
  `update:run` and `purge`, and the messages `PullSite`, `DeliverConfigurationPush` and `RunUpdatePlan` with their
  handlers.
- The Flex recipe, writing both halves commented out.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
