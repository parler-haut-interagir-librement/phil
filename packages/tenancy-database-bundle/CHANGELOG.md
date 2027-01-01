# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/tenancy-database-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Changed

- Requires `phil/ddd` only, no longer `phil/ddd-bundle`, which it did not use. An application that uses
  `phil/ddd-bundle` itself requires it in its own `composer.json`.
- Accepts `phil/tenancy-bundle` 0.5, the minor version its main branch opens, as well as 0.4.1.

## 0.3.1-alpha - 2026-12-29

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Security

- Requires `phil/tenancy-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-26

### Changed

- A request whose host serves a tenant is checked once instead of twice, as long as it stays in that tenant: three SQL
  queries instead of six with the placements and the suspensions in the database. A request that goes on in another
  tenant, that of its account, is still checked for that one.
- **Break.** A move is refused with `TenantNotCopyable`, before the tenant is suspended, when tables that are not
  tenant-scoped reference the rows it would delete ([limits](doc/moving-tenants.md#limits)).
- **Break.** A move waits `move.drain` seconds, 30 by default, once the tenant is suspended, and needs MySQL, MariaDB or
  PostgreSQL. `TenantMover` takes `MoveLocks`, a new service, and the wait. Requires `symfony/lock`.
- `phil:tenancy:database:move` resumes a tenant that an interrupted move left suspended in the target, and stops on
  SIGINT and SIGTERM: rolled back, or finished once the tenant is placed.

### Added

- `phil:tenancy:database:move --purge=<database>` deletes the rows a tenant left in a former database.

### Fixed

- A tenant refused with `TenantSwitchInTransaction` leaves the tenant before active, with its connection and its
  transaction: the connection was closed, and the work not committed was lost.
- A write that came in while the source of a move was emptied was deleted with it. The rows are locked from their
  comparison on, and those found in the source afterwards are listed.
- Two moves of one tenant at once are refused: each could delete the rows of the other.
- Emptying the source of a move deleted in cascade the rows that reference the tenant's from a table outside the plan.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Requires `phil/tenancy-bundle` 0.4.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-22

### Security

- Requires `phil/tenancy-bundle` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.

### Security

- Requires `phil/tenancy-bundle` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.10-alpha - 2026-12-16

### Changed

- Requires `phil/ddd-bundle` 0.4, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/tenancy-bundle` 0.2.6-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.9-alpha - 2026-12-11

### Added

- `RefuseTenantConnectionTransport` decorates the Doctrine transport factory of Messenger and refuses, with
  `QueueFollowsTenant`, a transport on the connection that follows the tenant, as soon as it is built: when a worker or
  `messenger:setup-transports` starts, or at the first message sent to it. A message sent in a dedicated tenant was
  written to that tenant's database, where the worker never read it. The message says to put the queue on a connection
  of its own on the shared database, such as `doctrine://messenger`, or on Redis; `doc/connection.md` shows how.

## 0.1.8-alpha - 2026-12-08

### Security

- `StoreTables::upsert()`, now marked `@internal`, writes the names of its table and columns into the statement and
  binds the values: it refuses, with an `InvalidArgumentException`, a name that is not a lowercase letter or `_` followed
  by lowercase letters, digits or `_`, and a column to replace that the row does not give. The bundle's stores call it
  with their own constant names, which pass; a key of a row taken from elsewhere can no longer reach the SQL.
- Requires `phil/tenancy-bundle` 0.2.5-alpha, whose documentation asks for FrankenPHP 1.14.1 or later in worker mode;
  earlier versions are no longer accepted.

## 0.1.7-alpha - 2026-12-02

### Fixed

- `MigrationRunner` no longer registers a shutdown function at each run. A worker that ran migrations again and again
  kept one per run, with the runner it held, until it stopped; the process now keeps one, registered by the first run,
  and each run takes back the stop of its migrations when it ends. A fatal error still stops the migrations in
  progress.

## 0.1.6-alpha - 2026-12-01

### Security

- Requires `phil/tenancy-bundle` 0.2.4-alpha, whose `TenantMiddleware` leaves the tenant after each message a worker
  consumed, so that the next message no longer starts in it; earlier versions are no longer accepted.
- `RollBackOpenTransactionsMiddleware`, on every bus after the `TenantMiddleware` of `phil/tenancy-bundle` and before
  the Doctrine middleware, rolls back the transactions a message a worker consumed left open, in the process that
  handled it, before the tenant is left. In a child of `messenger:consume --concurrency`, the next message, of another
  tenant, no longer runs inside the transaction, or behind the locks, of the previous one: the worker events that ended
  a message are dispatched in the parent, which holds no connection of the child.

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.
- `RollBackOpenTransactions` no longer listens to `WorkerMessageHandledEvent` and `WorkerMessageFailedEvent`; its
  `rollBack()` rolls back without leaving the tenant, for the middleware.
- The documentation of the connection explains `messenger:consume --concurrency`: where a message ends, and the
  connections of each child, to add up per database server.

## 0.1.5-alpha - 2026-11-29

### Security

- `RefuseUnavailableTenantMiddleware` also runs before the Doctrine middleware of a DBAL connection alone
  (`doctrine_dbal_ping_connection`, `doctrine_dbal_close_connection`, `doctrine_dbal_open_transaction_logger`,
  `doctrine_dbal_transaction`), through `TenantMiddleware::BEFORE` of `phil/tenancy-bundle`: the message of a
  suspended tenant is refused before a connection to its database is pinged or a transaction opened on it.

## 0.1.4-alpha - 2026-11-27

### Changed

- `RefuseUnavailableTenantMiddleware` carries Messenger's `#[AsMessageMiddleware(bus: '*')]`, after the `TenantMiddleware`
  of `phil/tenancy-bundle` and before the Doctrine middleware, and the bundle registers it autoconfigured: it goes on
  every bus without being listed. A bus whose configuration lists it keeps it where the configuration puts it.

## 0.1.3-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/persistence` 4.2,
  `phil/tenancy-bundle` 0.2, …), and of each development requirement (`doctrine/doctrine-bundle` 3.4,
  `doctrine/collections` 3.1).

## 0.1.2-alpha - 2026-11-20

### Changed

- It accepts `phil/tenancy-bundle` 0.2 beside 0.1.
- The tests check that a stopped process has ended with `kill -0`, without `ps`, which some containers do not install.
- The integration tests on a server hold a lock of that server, an advisory lock of PostgreSQL or a named lock of
  MySQL, from the creation of their databases to their removal: two processes or two checkouts that run them at once
  never drop the databases of each other.

## 0.1.1-alpha - 2026-11-17

The transactions left open at the end of a unit of work are rolled back, and the
tenant is left then, in a worker as in any other process.

### Added

- `RollBackOpenTransactions`, listening to `kernel.terminate`, `console.terminate`, `WorkerMessageHandledEvent` and
  `WorkerMessageFailedEvent`: a transaction still open on the connection that follows the tenant, or on
  `phil_tenancy_database.store_connection`, is rolled back at every level, with a warning that names the tenant only;
  a connection that cannot roll back is closed; a connection never opened is not created. The tenant is then left, and
  the connection returns to the shared database. `PhilTenancyDatabaseBundle::ROLLBACK_PRIORITY`.
- The integration test of two tenants taking turns in one worker, on MySQL and PostgreSQL: one kernel serving requests
  for the shared tenant, the dedicated one and the shared one again, then requests that throw in the middle of a
  transaction, each checked for its database, its identity map, its transactions and its cache.
- The documentation of what happens at the end of a unit of work and at the reset of a worker.

### Changed

- At `kernel.terminate`, after the application's listeners, the tenant of the request is left, rather than at the
  next request's reset: a listener of `kernel.terminate` with a priority below `-2048` runs outside the tenant.

## 0.1.0-alpha - 2026-11-14

### Added

- `TenantDatabaseRouter`, `TenantDatabaseMiddleware` and `TenantDatabaseDriver`: the parameters of the managed
  connection rewritten as it opens, never when the container compiles — the database name of a dedicated tenant, and
  the account, host and port of `TenantCredentials` when it gives them; a connection pinned to one database for a move.
- `TenantConnectionSwitch`, a tenant activation: the placement read on each entry, the connection closed and routed to
  the tenant's database, refused inside an open transaction (`TenantSwitchInTransaction`), the entity managers of the
  connection cleared at each change of tenant, and the shared database again on leaving and on `kernel.reset`, a
  transaction left open abandoned with a warning.
- `ConfiguredPlacements`, the `TenantPlacement` of `phil_tenancy_database.dedicated`; the `PlacedTenants` and
  `PlacementStore` ports.
- `DbalPlacementStore`, with `placement: dbal`: the placements in the table `phil_tenancy_placement` of the shared
  database, one row per tenant found by the SHA-256 of its reference, written by an upsert and read back through
  `Placement::dedicated()`; a move needs no code of the application.
- `TenantDatabaseAvailability`, with `DbalTenantDatabaseAvailability`, the default: the suspended databases and tenants
  in the table `phil_tenancy_suspension` of the shared database, kept until resumed, through a cleared cache, a
  deployment and a restart; `CacheTenantDatabaseAvailability`, with `availability: cache`, on the
  `phil_tenancy_database.availability` pool, built on `cache.app` and shared by every tenant, documented as not
  durable; `TenantAvailabilityGuard` and `TenantDatabaseUnavailable`.
- `StoreTables`, the two tables and their upsert for MySQL, MariaDB, PostgreSQL and SQLite, and `StoreSchemaListener`,
  which adds them to the schema `doctrine:migrations:diff` compares, for the connection that follows the tenant or for
  `store_connection`; no migration class is shipped, the application's diff writes the tables' migration into its own
  namespace.
- `PinnedConnection`: a connection of its own, with the parameters and configuration of the managed connection, pinned
  to one database — the source and the target of a move, and `phil_tenancy_database.store_connection`, the shared
  database of the `dbal` stores, closed with the kernel's reset.
- `RefuseUnavailableTenant`, the `503` with a `Retry-After` for a suspended tenant, before the firewall and after the
  account's tenant is resolved; `RefuseUnavailableTenantMiddleware`, which leaves the messages of a suspended tenant to
  the retry strategy.
- `MigrationRunner`, `MigrationTarget`, `MigrationResult` and `MigrationTargets`: the migration command run once per
  database in a process of its own, at most `concurrency` at a time, with a timeout; a database that fails is
  suspended and one that succeeds is resumed; the last 4 KiB of each output kept for the console, never logged.
- `MigrationStop` and the stop of a run: the running migrations sent SIGTERM, given `migrations.grace_period` seconds,
  then killed, and waited for, each interrupted one suspended, those not started left as they were and reported as
  such; a second request kills at once. An exception, or a fatal error at shutdown, stops the running migrations too:
  none outlives the console.
- The `phil:tenancy:database:migrate` command, with `--only` and `--concurrency`; stopped by SIGINT or SIGTERM, it
  waits for its migrations to stop, lists the databases it did not migrate and ends with 128 plus the signal's
  number.
- `TenantDatabaseCreator` and the `phil:tenancy:database:create` command: the database of a dedicated tenant created
  on the server of the shared connection, if missing, then migrated.
- `CopyPlan` and `CopyTable`: the tables of a tenant read from the mapping — tenant-scoped roots ordered by their
  references, the tables of a joined hierarchy, the join tables of many-to-many associations; `TenantNotCopyable` for
  tables that reference each other and keys of several columns.
- `TenantMover`, `MoveReport` and the `phil:tenancy:database:move` command: the tenant suspended, its rows copied in one
  transaction, compared table by table, its placement recorded, the source emptied unless `--keep-source`; any failure
  before that rolls the move back (`TenantNotMoved`). The sequences of PostgreSQL catch up with the copied keys.
- `DatabaseCredentials`, never dumped nor serialized, and `CredentialSeal`, the sealed format
  `ptdb.v1.xchacha20poly1305.`, bound to its database.
- The `phil_tenancy_database` configuration: `connection`, `entity_manager`, `placement` (`dbal` or a service id),
  `dedicated`, `credentials`, `availability` (`dbal`, `cache` or a service id), `store_connection`, `retry_after`,
  `migrations`, with its `grace_period`; `dedicated` beside `placement: dbal`, and a `store_connection` that follows the tenant, refused.
- Integration tests on real MySQL and PostgreSQL servers, skipped without them: two tenants of each kind in one
  request, the transaction refusal, the reset, the creation, a failed migration answered with a `503`, and moves that
  succeed, collide or lose their store; with the `dbal` stores, the placements read from the shared database while a
  dedicated tenant is entered, a move recorded in the table, and suspensions that survive a cleared cache. The MySQL
  tests read `PHIL_TENANCY_DATABASE_TEST_MYSQL_URL` with an account that may create databases. Without a server, the
  migration command in a console of its own, sent SIGTERM, sent SIGINT or ended by a fatal error while slow
  migrations run, leaves none of them running.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
