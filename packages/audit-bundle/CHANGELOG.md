# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/audit-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.0-alpha.

**When upgrading:** if the application registered an exporter or an eraser of its own under the module name `audit`,
remove it, or set `phil_audit.privacy: false`: phil/privacy-bundle refuses two modules of one name. Read a first export
before handing it over.

### Added

- With `phil/privacy-bundle` 0.6.4 or later, what a person did, and what was done to their account, are in the export of
  their data. Their erasure calls your `PersonalValueEraser`, named by `sources.doctrine.personal_values_eraser`; the
  rows and the account's identifier stay, and the report says so. See [A person's
  request](doc/commitments-and-erasure.md#a-persons-request).

### Changed

- Requires `phil/ddd` only, no longer `phil/ddd-bundle`, which it did not use. An application that uses
  `phil/ddd-bundle` itself requires it in its own `composer.json`.
- The development requirements accept `phil/tenancy-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

### Fixed

- `OtlpLogExporter` reads the answer of the collector: the facts it rejects while answering `200` are logged as an
  error, with their number, their segment and the reason given. They were lost to the dashboard without a word. The
  bundle now requires `psr/log` and `ext-mbstring`.
- `DashboardFeed::feed()` shares its limit between the segments. The first ones, when they always filled it, kept the
  others from ever being sent.

## 0.4.3-alpha - 2026-12-29

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.4.2-alpha - 2026-12-26

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- An anchor that cannot be read is said: `JsonLinesAnchorStore::anchors()` throws `UnreadableAnchors`, with the file
  and the number of the line, for a damaged line, a file that cannot be read or a storage that is not mounted. A
  damaged line was skipped and an unreadable file read as empty, so that a trail rewritten along with its anchor file
  passed for sound. `phil:audit:verify` then fails, with the reason in `error` of its JSON, and `phil:audit:purge`
  removes nothing. A file whose damaged lines were skipped until now fails the verification: restore it from its
  storage.
- Refuses `phil/tenancy-bundle` before 0.4.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.4.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/tenancy-bundle` 0.3, the minor version published on 2026-12-18, and no earlier
  one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.4.0-alpha - 2026-12-18

### Added

- `phil:audit:verify --format=json` writes each segment with its state and its breaks, then the number of alarms and
  of explained breaks and whether the trail holds; never the facts of a row. The exit code is unchanged.
- A Symfony AI Mate extension, through `extra.ai-mate` of `composer.json`: the tool `phil-audit-verify` gives a coding
  agent that report, run by the application's console. `symfony/ai-mate` is suggested, 1.0 beta or later. See
  `doc/hash-chain.md`.
- `AuditQuery::inTransaction()` reads every row of one unit of work. The transaction stays in the payload, so the row
  hash does not change: MySQL and MariaDB derive a virtual column `transaction_id` from the payload, PostgreSQL a
  stored one, each indexed; SQLite is read on the payload itself. A row names a transaction when its payload is a JSON
  object whose `transaction_id` is an identifier of 1 to 64 characters (`Domain\Chain\Transaction`). A table created
  before gets the column at the next schema difference; on PostgreSQL adding it rewrites the table.
- With `transaction_id`, a message sent to a transport carries the unit of work that sent it in a `TransactionStamp`,
  and the worker that handles it opens that unit again: the request and what its messages did share one
  `transaction_id`. A stamp that is not an identifier opens a unit of its own.
- Every event recorded under an account taken with Symfony's switch user carries `impersonator_identifier`, the
  `AuditActor` identifier of the account that switched, through the new port `ImpersonatorResolver` and its adapter
  `SecurityImpersonatorResolver`, registered with SecurityBundle.

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- The development requirements accept `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/http-foundation`, `symfony/http-kernel`, `symfony/security-core`, `symfony/security-http` and
  `symfony/workflow` before 8.2.2 when installed: the package runs them when the application has them, and the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/security-http` `CVE-2026-149632` (high),
  `CVE-2026-149629`, `CVE-2026-151728` and `CVE-2026-151739`; `symfony/workflow` `CVE-2026-151742`.

## 0.3.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-15

### Security

- The JSON Lines file of the feed (`feed.json_lines`) is created with a mode of its own, whatever the umask of the
  process: `feed.json_lines_mode`, `'0600'` by default, `'0640'` or `'0660'` for a collector that reads it through its
  group. A file found open to more than that mode, as a rotation may recreate it, is not written to: the batch fails
  and is sent again once the mode is fixed. Under a umask of `0022`, the file was readable by every local account,
  with the actors, records, tenants and actions it holds (audit P-95). `JsonLinesFactExporter` takes the mode as its
  second argument.

### Added

- The purge (`phil_audit.purge`, `phil:audit:purge`): the segments whose last row is older than a retention are removed
  whole once an anchor holds their first row and their head, the purge recorded first in a service segment
  (`audit.purges`) in the bundle's own encoding (`Purge`, kind `purge`); the anchors stay, and verification retires
  those of the rows removed against that record. `SegmentPurger` is the port that deletes, `DbalSegmentPurger` its
  adapter, on a connection of its own if need be.
- An **Audit trail** panel in the Symfony profiler, in debug: the rows recorded during the request, their facts and
  hashes, never their payload (`AuditDataCollector`).

### Changed

- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.2.0-alpha - 2026-12-11

### Added

- Automatic sources, each behind its key under `phil_audit.sources` and off by default: the changes of `Auditable`
  Doctrine entities (`#[AuditPersonal]` fields as salted commitments, their salts to a `PersonalValueKeeper` or dropped;
  `#[AuditIgnore]` fields and the `ignore` list left out), the events of Security (login, failed login, logout, switch
  of user), the end of console commands with their exit code, and Messenger messages sent, handled and failed.
- `transaction_id: true`: each event's payload carries the random identifier of the request, command or worker message
  it belongs to (`TransactionScope`, `TransactionIds`).
- Requires `ext-sodium` and `symfony/service-contracts`.
- The reading guide shows the recent events of an account: a query by actor, segment and action prefix over a period,
  read with `each()` and stopped early, as `phil/identity-provider-bundle` reads its recent activity page.

## 0.1.3-alpha - 2026-12-08

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.
- The development requirements take `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer
  accepted.

## 0.1.2-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.1.1-alpha - 2026-11-24

### Added

- Reads of sensitive data: `Facts::read($what, $subject, $actor, $tenant)` builds the facts of a read, the action
  `read.` then what was read, always naming the record read; `Facts::READ_PREFIX` and `Facts::isRead()`;
  `AuditTrail::recordRead()` records one; `AuditQuery::reads()` keeps the reads only. The
  [reading guide](doc/reading.md#reads-of-sensitive-data) says when to record a read and what volume to expect.
- The [ASVS 5.0 mapping](doc/asvs.md).
- Tests of a clock in another time zone, through storage and verification, and of the end of daylight saving time;
  of facts holding a carriage return, a NUL byte, a terminal escape or another control character, refused when written
  and not intact when stored.

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `symfony/http-client-contracts` 3.8).

## 0.1.0-alpha - 2026-11-14

### Added

- The hash chain: `AuditRow`, `RowKind`, `Anchor`, `Domain\Contract\AuditRowRepository` (with `first($segment)` and
  `rowsAfter($segment, $sequence, $limit)`), `Domain\Exception\ChainConflict`, `ChainVerifier`, `ChainBreak`; the facts
  each row is indexed by and its hash covers, `Facts` and `Subject` (action, actor, subject, tenant: identifiers, an
  actor never an e-mail address), and a row whose segment, version or facts hold a line break is not intact; the ports
  `Domain\Contract\CanonicalSerializer` (port only; no implementation shipped, on purpose (a one-way door)),
  `Domain\Contract\AnchorWriter` (port only) and `Domain\Contract\AnchorReader`. Verification hashes the payload as
  stored. `ChainVerifier` reads the rows once and keeps only the anchored heads it finds, the first hash and the
  discontinuity rows: memory does not grow with the segment, and each anchor is a lookup. The anchors that hold are
  sorted by period once, the next one after a lost anchor is found by a binary search, and the latest head found answers
  for every discontinuity. A lost anchored head is accepted only when a discontinuity row recorded after that anchor's
  period, and no later than the next anchor that still holds, is covered by that anchor; once a segment has anchors, a
  discontinuity row no anchor covers is a break. A break a discontinuity explains is still returned, marked `explained`
  (`ChainBreak::isAlarm()`).
- One chain per site: `SiteSegment`, the segment of one tenant (the segment named, `.t-` and 32 hexadecimal digits,
  128 bits, of the SHA-256 of the tenant, with test vectors; a segment name of at most 29 characters); with
  `site_segments`, `AuditTrail` records each tenant's rows, and a site's discontinuity, in its own segment;
  `ChainVerifier` refuses in a site segment a row of another tenant, or of none, taking each tenant's digest once per
  segment; `ChainStatus` shows a tenant its own segments only; `TrailVerification` and `phil:audit:verify --tenant`
  verify one site; `SegmentStatus::site()` and `base()`.
- The feed to dashboards: `DashboardFeed`, which sends the facts recorded since its place in each segment, read on
  the key a batch at a time, at least once, bounded per run, with `lag()`; `ExportedFact`, identifiers only and never
  a payload; the ports `FactExporter` and `FeedCheckpoints`; `JsonLinesFactExporter`, `OtlpLogExporter` (OpenTelemetry
  logs over OTLP/HTTP and JSON, redirects never followed, the endpoint read by `phil/url` as the container compiles),
  `DbalFeedCheckpoints` and the table `phil_audit_feed`, whose places only move forward; `ExportFailed`;
  `phil:audit:feed`, and `FeedOnRecorded`, which feeds after each `AuditRecorded` message.
- `Domain\Commitment\Salt`, `Domain\Commitment\Commitment`.
- `AuditTrail`, which stamps a row with the current tenant and tells the `AuditNotifier` once it is recorded,
  `Anchoring`, which reads the first and head rows of each segment, and `TrailVerification`.
- The read side: `AuditQuery` (actor, action or action prefix, subject or subject type, segment, tenant, half-open
  period, order, page size), `Cursor`, `AuditPage`, the port `AuditLogReader`; `AuditLog` (`page()`, `history()`,
  `row()`, `each()`), held to the current tenant, which holds every row a reader answers to the query with `===`
  (`AuditQuery::matches()`); `ChainStatus`, `SegmentStatus` and `ChainState` for a viewer.
- The ports `TenantScope`, `ActorResolver`, `AuditNotifier` and `PayloadReader`, the interfaces `AuditActor` and
  `Auditable`, and the message `AuditRecorded`, which carries a row's segment and sequence only.
- `DbalAuditRowRepository`, its table — the facts in columns of their own, an index for each way of reading; the
  tenant, the actor and the record's identifier in the binary collation of MySQL and MariaDB (`utf8mb4_bin`) or the
  `C` collation of PostgreSQL, so that one tenant never reads another's rows — and schema listener
  (`AuditTable::configure($schema, $platform)`, `AuditTable::binaryCollation()`); `DbalAuditLogReader`, which pages on
  the key and keeps only the rows that pass the query with `===`, and `ScanningAuditLogReader`;
  `JsonLinesAnchorStore`.
- `WorkflowAuditListener`, `MessengerAuditNotifier`, `TenancyTenantScope` and `SecurityActorResolver`, each
  registered when its component is, and `ContextPass`, which removes an adapter whose service is missing.
- The keys `connection`, `serializer`, `anchor_writer`, `anchor_reader`, `anchor_file`, `dispatch_bus`,
  `workflow_segment`, `site_segments` and `feed` (`name`, `batch`, `exporter`, `json_lines`, `otlp`, `checkpoints`). The
  clock is required: `AuditTrail` and `AnchorCommand` take a `ClockInterface` before their optional arguments, and the
  bundle wires the container's `clock` service, without falling back to the system's time.
- `phil:audit:anchor` and `phil:audit:verify`, which prints the breaks a discontinuity explains, marked `explained`;
  such a segment reads `holds, with N explained break(s) to review`, and the command fails on them as on alarms
  until `--accept-explained` is given, once they were reviewed; an alarm fails it with or without the option.
- The benchmarks of the verifier, the reader and the feed, and the fuzz targets `cursor-token` and `site-segment`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
