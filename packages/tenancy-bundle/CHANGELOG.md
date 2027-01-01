# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/tenancy-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.0-alpha.

### Added

- `TenantHosts`, `TenantScope` and `link_hosts`: the host of a tenant, for the links made outside a request.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- The documentation says what the bundle keeps: references of tenants, and no personal data.

### Fixed

- A link made in a worker, with `--tenant` or in `within()`, for a tenant that has its own host, names that host: it
  named the one of `default_uri`, the same for every shop. See [upgrading](doc/upgrading.md#from-04-to-05).
- Entering and leaving a tenant works again in debug mode with Symfony's profiler, as in the `dev` environment: it failed
  with "Call to undefined method Symfony\Component\Cache\Adapter\TraceableAdapter::activate()". The profiler traces each
  cache pool through a service of its own, which had also taken the tag of the tenant activations. The scoped pool is now
  the service `<pool>.phil_tenancy.scoped`, the only one with this tag. Production was not affected.

## 0.4.1-alpha - 2026-12-29

### Fixed

- An account that must choose its tenant and give a second factor of `phil/identity-provider-bundle`, or accept the terms
  of `phil/terms-bundle`, signs in again: the selector and that step sent it to each other for ever. The routes of these
  steps, `ResolveActiveTenant::REQUIRED_STEPS`, no longer wait for the choice, which comes next. See
  [upgrading](doc/upgrading.md#from-040-to-041).
- Requires `psr/container`, whose `ContainerInterface` the listener that remembers the tenant of a login takes: it was
  installed only because Symfony requires it.

### Security

- [FrankenPHP's worker mode](doc/integrations.md#frankenphps-worker-mode) asks for FrankenPHP 1.14.3 or later in worker
  mode: its notes list six flaws, three medium and three low, one of them in worker mode, on file systems that ignore
  case. The page names the two that the installation avoids, which have no fix in the code.

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.4.0-alpha - 2026-12-26

### Changed

- Out of debug mode, the encrypted columns of the tenant-scoped entities are kept in `cache.system`, by build of the
  container. With the [data keys per tenant](doc/tenant-keys.md), each process loaded the metadata of every entity at
  its first flush: under PHP-FPM, 2.5 ms per request that writes, for 100 entities, and less than 0.1 ms now. Only the
  mapping is kept, never the data of a tenant. `TenantEncryptedColumns` takes the cache and the build as optional
  arguments.
- **Break.** The sessions of the providers `authentication.tenant_user_providers` names are scoped to the tenant their
  accounts signed in on. An account of `default` signed in on no tenant, or a provider two tenants share, now needs
  `shared_sessions`, `shared_tenants` or an `AccountSharing` ([upgrading](doc/upgrading.md#from-03-to-04)).
- **Break.** The tenant of a login is remembered for each firewall context: `RememberSignInTenant::SESSION_KEY` gives
  way to `SESSION_KEY_PREFIX`, followed by the context, and the open sessions ask for a new login.
- **Break.** Scoping needs `symfony/security-bundle`, suggested in place of `symfony/security-http`.
- **Break.** The "remember me" cookies of the scoped firewalls given before this version are refused: these accounts sign
  in again. The secret of these firewalls cannot be empty. Requires `ext-sodium`.
- **Break.** Entering another tenant throws `UnwrittenTenantWork` when a collection of tenant-scoped entities on a shared
  entity has changed since the last flush, or when an insertion waits behind the `cascade` of a tenant-scoped entity:
  flush first ([upgrading](doc/upgrading.md#a-change-of-tenant-can-be-refused)).
- **Break.** A tenant-scoped entity in Doctrine's second-level cache throws `MisconfiguredTenantScope`.
- A tenant refused by a `GuardedActivation`, a new port, leaves the unit of work in the tenant before, with its entities
  and its transaction; `enter()` left it in none.
- **Break.** `TenantScopedUserProvider` takes a `SignInReach` in place of the context, the sharing and the flag;
  `DoctrineTenantActivation` takes an optional logger.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- With `authentication.tenant_user_providers`, the session of an account signed in on one tenant, its cookie copied to
  the host of another that the same firewall serves, was signed in there: the firewall tried the other providers of
  `security.providers`, and the account's own refreshed it.
- A provider declared by `id` in `security.providers` and listed under `authentication.user_providers` was not scoped:
  the firewall kept the service behind it.
- Signing in on one firewall no longer moves the session of another to the tenant of that login: an administrator of one
  tenant, signed in as a customer on a second one, opened the administration of the second.
- The "remember me" cookie of a scoped firewall names the tenant it was given on, signed: copied to the host of another
  tenant, it signed in there the account of the same identifier.
- A collection of tenant-scoped entities loaded on a shared entity is unloaded when the tenant changes: the next tenant
  read the entities of the one before in it, and a flush could write or delete them there.
- The second-level cache of Doctrine is refused to tenant-scoped entities: `find()` returned the entity of another tenant.
- With row-level security, a persistent PostgreSQL connection that opens in no tenant has its variable emptied: it kept
  the tenant of the request before.

## 0.3.1-alpha - 2026-12-22

### Security

- [FrankenPHP's worker mode](doc/integrations.md#frankenphps-worker-mode) asks for FrankenPHP 1.14.2 or later in worker
  mode: that release fixes thirteen flaws, one of them high, for a `root` built from a value of the client, and three in
  worker mode.
- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Added

- Files per tenant: the Flysystem storages `storage.filesystems` lists are decorated by `TenantScopedFilesystem`, which
  puts every path in a directory of the active tenant, `tenant.<reference>` or `tenant-<SHA-256 of the reference>`, and
  shows that directory only in a listing. With no tenant active, every call fails with `NoActiveTenant`; a path that
  climbs above the tenant's directory is refused with Flysystem's `PathTraversalDetected`. Needs `league/flysystem`,
  suggested.

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- A message a handler dispatches with `DispatchAfterCurrentBusStamp` keeps the tenant of the message being handled. In
  a worker, Messenger held it back until that message was handled, by when the worker had left the tenant: it was sent
  without `TenantStamp`, or handled in no tenant, where the Doctrine filter fails closed but `cache.app` is the
  namespace every tenant shares. `TenantStampMiddleware`, new, stamps a message with the tenant it is dispatched in
  before `dispatch_after_current_bus`, and `TenantMiddleware` handles a stamped message dispatched in no tenant in the
  tenant of its stamp, then returns to none. `TenantMiddleware` no longer stamps: an application that redefined it without
  autoconfiguration, to list it on some buses only, does the same for `TenantStampMiddleware`.
- `phil:tenancy:rls:check` weighs every policy that applies to the role of the connection, not only the bundle's:
  another permissive policy of the role, whatever it reads, fails the check, since PostgreSQL adds the permissive
  policies of a command together and one of them can open the rows of every tenant. The bundle's policy must be
  permissive, for every command, apply to the role, and its `USING` and `WITH CHECK` must both be exactly its
  predicate, `<column>::text = current_setting('<setting>', true)`: before, any condition that named the session
  variable passed, `... OR true` included. Restrictive policies, and those of other roles, are left alone.
- Refuses `symfony/cache`, `symfony/mailer`, `symfony/mime`, `symfony/security-core` and `symfony/security-http` before
  8.2.2 when installed: the package runs them when the application has them, and the security releases of Symfony of
  2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/cache` `CVE-2026-149635` (high) and `CVE-2026-149637` (high); `symfony/mailer` `CVE-2026-149610` and
  `CVE-2026-151733`; `symfony/mime` `CVE-2026-149604` (high), `CVE-2026-149605` (high), `CVE-2026-149606` (high),
  `CVE-2026-149607` and `CVE-2026-149608`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`; `symfony/security-http` `CVE-2026-149632` (high), `CVE-2026-149629`, `CVE-2026-151728` and
  `CVE-2026-151739`.

## 0.2.6-alpha - 2026-12-16

### Changed

- Requires `phil/ddd-bundle` 0.4 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.5-alpha - 2026-12-08

### Added

- Data keys per tenant: with a data key store of Symfony's KeyManagement (`key_management.store`) and its Doctrine ORM
  bridge, the `#[Encrypted]` columns of a `#[TenantScoped]` entity are encrypted under a data key of their tenant and of
  their column, `tenant:<SHA-256 of the tenant>:<scope of the column>`, while the entities every tenant shares keep the
  data key of their column. `TenantScopedEnvelopes` decorates `key_management.stored_envelope_encrypter` and refuses
  such a value in no tenant; `TenantKeyGuard` refuses a flush that would encrypt it under the key of another tenant than
  its own, even with the filter disabled; a key named both by a tenant-scoped entity and by a shared one stops the first
  encryption with `MisconfiguredTenantScope`. On by default, `phil_tenancy.tenant_keys: false` turns it off.
- `TenantDataKeys::destroy()` and the `phil:tenancy:keys:destroy` command, confirmed or `--force`, delete the data keys
  of a tenant that leaves and make the store of the process forget them: its encrypted values can no longer be read,
  while the other tenants read theirs. The documentation says what the destruction does not reach: the backups taken
  before, the blind indexes and the columns in the clear.

### Changed

- The Messenger documentation says that `--memory-limit` also stops the parent of `messenger:consume --concurrency`
  once its own memory passes the limit, and that the whole worker then learns every group again.
- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- [FrankenPHP's worker mode](doc/integrations.md#frankenphps-worker-mode) asks for FrankenPHP 1.14.1 or later in worker
  mode, a `worker` declared by its `file` without a `match` rule, a fixed `root` for `php_server`, and `random_int()` or
  `Random\Randomizer` rather than `mt_rand()`, `rand()` or `shuffle()`, which a worker never seeds again.

## 0.2.4-alpha - 2026-12-01

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.
- `TenantMiddleware` leaves the tenant once a message a worker consumed (Messenger's `ConsumedByWorkerStamp`) is
  handled or has failed, in the process that handled it, even when its handlers entered another tenant. In a child of
  `messenger:consume --concurrency`, where the worker events of a message are dispatched in the parent and the services
  are reset only every N messages with `--no-reset=N`, or never with `--no-reset`, the next message, of any tenant, no
  longer starts in the tenant a handler of the previous one entered. A message received from the `sync://` transport
  still returns to the tenant of its request or command.

### Added

- The Messenger documentation explains `messenger:consume --concurrency` for a tenant application: what runs in the
  child and in the parent, the connections multiplied by the size of the pool, the first message of each group after
  every restart, transports and workers for slow and urgent messages, `--time-limit`, `--memory-limit`, and batch
  handlers that process one tenant at a time.

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.

## 0.2.3-alpha - 2026-11-29

### Security

- `TenantMiddleware` also runs before the Doctrine middleware of a DBAL connection alone, `doctrine_dbal_ping_connection`,
  `doctrine_dbal_close_connection`, `doctrine_dbal_open_transaction_logger` and `doctrine_dbal_transaction`, which
  `TenantMiddleware::BEFORE` now lists: a received message no longer pings its connection or opens its transaction on
  the connection of another tenant, or of none, before entering the tenant of its stamp.

## 0.2.2-alpha - 2026-11-27

### Changed

- `TenantMiddleware` carries Messenger's `#[AsMessageMiddleware(bus: '*')]`, and the bundle registers it autoconfigured:
  it goes on every bus without being listed, in front of the middleware that sends and handles the message and before
  the Doctrine middleware (`TenantMiddleware::BEFORE`), so that the connection they open is the tenant's. A bus whose
  configuration lists it keeps it where the configuration puts it.

## 0.2.1-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/persistence` 4.2),
  and of each development requirement (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/cache-contracts`
  3.8).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.2.0-alpha - 2026-11-20

In a shared database, an entity loaded for one tenant is no longer found from another
through Doctrine's identity map, a flush no longer writes another tenant's entity, and a tenant that cannot be entered
leaves no tenant half-active. Code that switches tenants with changes not yet flushed, or keeps entities loaded across
`within()`, has to change: see [Upgrading](doc/upgrading.md).

### Added

- `TenantWriteGuard`, registered on `onFlush` with `doctrine_filter`, and `CrossTenantWrite`: a flush that would insert,
  update or delete a tenant-scoped entity of another tenant than the one set on the filter is refused; a unit of work
  in no tenant, or with the filter disabled or suspended, writes as before.
- `ActiveTenantFilter::tenant()`, `TenantColumn::field()` and `EntityTenant::of()`.
- `doc/upgrading.md`: from 0.1 to 0.2.

### Changed

- A change of tenant detaches the tenant-scoped entities of every filtered entity manager: an instance loaded before
  `enter()`, `leave()` or `within()` is no longer managed afterwards, and a change made to it and not flushed before
  the switch is not written.
- A flush that writes a tenant-scoped entity of another tenant than the active one throws `CrossTenantWrite`, and
  nothing is written.

### Security

- `find()`, `getReference()` and lazy associations answered from Doctrine's identity map, before the filter: an entity
  loaded while one tenant was active was returned after `within()` another, or after leaving the tenant.
  `DoctrineTenantActivation` detaches the tenant-scoped entities of every filtered entity manager when its tenant
  changes; an entity scheduled for insertion or deletion stays, and the write guard refuses to flush it under another
  tenant.
- An activation that failed in `TenantContext::enter()` left the tenant set on the context and on the activations
  before it, and `within()` did not return to the tenant before: a failure now deactivates every activation, leaves no
  tenant active and is thrown again; `within()` returns to the tenant before; `leave()` reaches every activation even
  when one fails.

## 0.1.0-alpha - 2026-11-14

### Added

- `TenantId`, `ReachableTenants`.
- `ActiveTenantRule`, `Resolution`, `Outcome`, `TenantNotReachable`, `NoActiveTenant`.
- `ActiveTenantStore`, `ReachableTenantsProvider`, `TenantActivation` ports.
- `ActiveTenant`, registered once `reachable_tenants` is configured.
- `TenantContext` and its activations, with `DoctrineTenantActivation`.
- `SessionActiveTenantStore`, the default store, in the application's own session.
- `TenantScoped`, `ActiveTenantFilter`, `MisconfiguredTenantScope`; the filter is registered enabled on the default
  entity manager (`doctrine_filter`), and reads the `#[TenantScoped]` attribute of an entity class once and keeps its
  column.
- The `phil_tenancy` configuration: `store`, `reachable_tenants`, `doctrine_filter`, `request`, `console`,
  `row_level_security`.
- `ResolveActiveTenant`, the request listener, with the selector route and ignored routes.
- `SwitchActiveTenant` and its route `phil_tenancy_switch`, same-origin only. A `target` that holds a control
  character or whitespace, or that is not valid UTF-8, sends to the site's root: browsers drop a tab or a line break
  from a URL, so `/<TAB>/host` would leave the site as `//host`.
- `#[CurrentTenant]` and its argument resolver.
- The `active_tenant()` and `reachable_tenants()` Twig functions.
- The `--tenant` option of every command.
- `TenantMiddleware` and `TenantStamp` for Messenger; the stamp carries the tenant's reference only, and refuses a
  value that is not one.
- The row-level security of PostgreSQL, optional and off by default: `TenantSession`, which sets the active tenant in
  a session variable of each connection through `TenantSessionMiddleware`; `RowLevelSecurityPolicies` and the
  `phil:tenancy:rls:policies` command, which print the policies of the tenant-scoped tables for a migration; the
  `phil:tenancy:rls:check` command; `RowLevelSecurityConfig`, `TenantTable` and `TenantColumn`, which the filter
  reads too. Tested on a real PostgreSQL, and skipped without one.
- The tenant of each host: `phil_tenancy.hosts`, read through `phil/url`; the `HostTenants` port and
  `ConfiguredHostTenants`; `ResolveHostTenant`, before the firewall; the `HostTenantResolved` event. A request already
  in a tenant is not resolved again by `ResolveActiveTenant`.
- Host aliases: `phil_tenancy.host_aliases`, each alias the canonical host it stands for and serving its tenant; the
  `HostAliases` port, implemented by `ConfiguredHostTenants`; `RedirectHostAlias`, before `ResolveHostTenant` and the
  firewall, sends an alias to its canonical host — `301`, `308` for a method other than `GET` and `HEAD` — unless
  `redirect_host_aliases: false`.
- Shops by domain: `phil_tenancy.shops`, `ShopNetwork` (catalogues included one level deep, shared customer
  accounts), `OrderOrigin` and `ShopContext`.
- Authentication per tenant: `phil_tenancy.authentication`, `TenantScopedUserProvider`, which decorates each listed
  user provider, `RememberSignInTenant`, and the `AccountSharing` port with `ConfiguredAccountSharing`.
- Firewalls and user providers of each tenant: `authentication.tenant_firewalls`, each a `TenantRequestMatcher` named
  `phil_tenancy.request_matcher.<name>` for the `request_matcher` of a firewall; `authentication.tenant_user_providers`,
  each a `TenantUserProviders` named `phil_tenancy.user_provider.<name>`, which loads the accounts of each tenant from
  its own provider and those of the others from the default, and knows no account without either.
- Mail per tenant: `phil_tenancy.mailer`, `TenantTransports`, which decorates `mailer.transports`, the
  `TenantMailSettings` port, `ConfiguredTenantMailSettings` and `TenantMail`; a tenant without a domain of its own is
  sent from the platform's sender with its own `Reply-To`.
- `ResolveActiveTenant` refuses with a `403` a signed-in account on the host of a tenant it cannot reach, a session
  that signed in on a central domain whose cookie the hosts share included; `ActiveTenant::canReach()`. A visitor who
  is not signed in stays in the host's tenant.
- A session opened in no tenant — on a central host whose cookie the hosts share — is signed in there only: on the
  host of a tenant, `TenantScopedUserProvider` refuses it unless `authentication.shared_sessions: true`, an
  `AccountSharing` that shares it — `isShared()` takes a `null` `$signedInOn` —, or the reachable tenants and the
  request listener decide.
- `ResolveHostTenant` logs a warning, once per process, while `phil_tenancy.hosts` serves a tenant and
  `framework.trusted_hosts` is not set.
- Cache per tenant: `phil_tenancy.cache`, on by default when `symfony/cache` is installed. `TenantCachePass` decorates
  `cache.app` and every pool built on it with `TenantScopedPool`, which moves each call into the active tenant's
  sub-namespace through `withSubNamespace()`, and `cache.app.taggable` and the tag-aware pools with
  `TenantScopedTagAwarePool`, which prefixes every tag with the tenant's namespace; no tenant active is the global
  namespace. The tenant is read on each call; entering or leaving a tenant and `kernel.reset` commit what was saved
  deferred in its own tenant. Symfony's own shared pools and `cache.global_pools` stay shared; `TenantCacheNamespace`,
  `TenantPools` and `TenantTags`.
- The `TenantPlacement` port and the `Placement` value object: whether a tenant lives in the shared database or in a
  database of its own, named by a checked identifier; the bundle registers no implementation.
- Leaving the tenant enables the Doctrine filter afresh on every entity manager that knows it, one whose filter was
  disabled for cross-tenant work included.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
