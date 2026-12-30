# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/checkin-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.1-alpha.

### Security

- An admission rule no longer calls `constant()` nor `enum()`: whoever writes the rules, such as the staff of an event
  whose rules are kept in a database, could test any constant of the application, one yes or no at a time. `min()`,
  `max()` and `count()` stay. **A rule that calls one of the two no longer parses**: in the configuration, it stops the
  build with the name of its checkpoint; from a provider, it refuses every entry. Give the
  value through the `attributes` instead: see [Rules](doc/configuration.md#rules).

## 0.6.0-alpha - 2026-12-29

### Added

- The desk warns the team when a holder comes in while their presence was to verify, online or offline, and holds nobody
  back: the optional targets `toConfirm` and `confirm`, the action `#confirm`, `data-to-confirm`, the event `confirmed`
  and the label `toConfirm`, in English and French. Without the target, the warning goes with the result. **Add both
  targets to your page**: see [A presence to confirm](doc/javascript.md#a-presence-to-confirm).
- `POST /scan` answers `toConfirm`, and the event `checked` carries it.

### Changed

- Requires `phil/checkin` 0.4, which says when a presence is to verify.

### Fixed

- The ledger says that a presence is to verify when an exit scanned offline is synchronised after the return of its
  holder, who was counted as out while on the site, or when a holder inside was refused their exit, their credential
  revoked or the door not theirs. The scans already recorded are read the same way: no migration.
- `POST /scan` answers `attendance.toVerify`, and the desk keeps it: offline as online, a holder whose presence is to
  verify may check out.

## 0.5.0-alpha - 2026-12-26

### Added

- `DeskConfig::for()` gives the controller `batchLimit`, the value of `offline.batch_limit`.
- The desk counts the offline scans the server answers `rejected` or `collision`, which leave the journal without being
  recorded: shown in the optional target `unrecorded`, a live region, or in `state` without it, in English and French,
  in `data-unrecorded`, and in the event `phil--checkin-bundle--checkin-desk:unrecorded`, which carries numbers only.
  Before, the desk said `Online` and nobody knew an entry was missing.
- The labels `pendingOne`, `unrecorded` and `unrecordedOne`.
- `data-list-kept`, and `list not kept: do not close this page` in `state`, label `listNotKept`, when the device could
  not keep the manifest, or keeps it only in the memory of the page. Before, the desk said `Online`, and once opened
  again without the network it had no manifest, or an old one.

### Fixed

- With `offline.batch_limit` under 500, a journal longer than the limit never left the device: the controller sent up
  to 500 scans, the server refused them whole, and the same batch started again every minute until the scans were too
  old. The controller now sends as many scans as the server takes.
- On `localStorage` or in memory, a scan decided while another change of the journal was being written could be lost,
  or a scan already synchronised could come back. A change is now read and written at once, under a lock the tabs share
  on `localStorage`, and a read that fails no longer empties the journal.
- The move from `localStorage` to IndexedDB no longer drops a journal the browser failed to read, nor a scan another
  tab wrote during the move.
- A scan decided offline and the attendance it changes are kept together or not at all. Written one after the other, a
  store that refused the second left a holder already admitted whose scan never reached the server, and one that
  refused the first left the credential free to enter again.
- When the server recorded the journal but its report was lost, the next manifest counted those scans and the desk
  counted them again: a ticket for two entries, used once, was refused. The desk now keeps its manifest, while it is
  valid, until the server's report arrives.
- A fresh manifest and the attendance of the scans still in the journal are written in one transaction: a page closed
  between the two no longer admits a holder again.
- The scans of a credential answered through `phil-checkin:lookup` are no longer counted twice when a fresh manifest
  arrives before they are sent.
- One scan waiting reads `1 scan to send`, no longer `1 scans to send`.

## 0.4.0-alpha - 2026-12-18

### Added

- `profiles`: the profile of the devices — `kiosk`, `scanner` or `desk` of `phil/checkin` — by default and by
  checkpoint, or answered by the application's `Application\Contract\DeviceProfiles` named in `profiles.provider`;
  the service is aliased for the application's own screens, such as a search by name, to ask.
- `DeskConfig::for()` gives the controller the profile and its `actions`; the controller keeps to them.

### Changed

- `CheckInRecorded::synchronised()` takes the `CheckIn` the synchronisation wrote, in place of the scan, the checkpoint,
  the device and the conflict.
- Requires `phil/checkin` 0.2.1-alpha, for `SyncReport::recorded()` and the device profiles; earlier versions are no
  longer accepted.
- The default profile is `scanner`: entries, exits, offline and labels, as before.
- Accepts `phil/checkin` 0.3, the minor version its main branch opens, as well as 0.2.1.

### Security

- A journal that repeats an identifier for another scan no longer hides the scan recorded from the listeners of
  `CheckInRecorded`, nor dispatches one never recorded: the endpoint dispatches the check-ins the synchronisation wrote,
  never the scans sent. Before, the statuses were matched back to the scans by identifier, the last one winning: a scan
  recorded, then a collision under its identifier, dispatched nothing, and a scan rejected, then one recorded under its
  identifier, dispatched both.
- The endpoints keep to the closed list of actions of the device's profile, after CVE-2026-131166 of pretix, where a
  kiosk could search attendees by name: a `kiosk` lets holders in, online, and gets 403 `not_allowed` for an exit, a
  manifest or a journal; its answers carry no label, and the controller shows none, sends no exit and keeps nothing
  offline. The bundle searches nobody by name; an application's search serves a `desk` only.
- Offline, a credential the manifest revokes stays revoked when a listener of `phil-checkin:lookup` answers for its
  code: a signed code outlives its revocation, and a listener's answer could admit it. Tested after CVE-2026-127138 of
  pretix: a ticket revoked, the network cut, the scan refused and journaled as revoked.
- The documentation no longer lends `phil/qr-attendance` a listener of `phil-checkin:lookup`: no package answers it yet,
  and offline a signed code the manifest does not hold is refused.
- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.

## 0.3.1-alpha - 2026-12-16

### Security

- Requires `symfony/expression-language`, `symfony/http-foundation` and `symfony/security-core` 8.2.2: the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/expression-language` `CVE-2026-149633` (high); `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.

## 0.3.0-alpha - 2026-12-15

### Added

- `DoctrineCheckInLedger` implements `Phil\Checkin\Contract\AdmissionHistory`: the admissions of credentials read
  back in the order scanned, for the report of the passes of several days of `phil/checkin`. With `store: doctrine`
  or `memory`, the ledger is aliased as `AdmissionHistory` too; an application's own ledger aliases it itself.

### Changed

- Requires `phil/checkin` 0.2.0-alpha, released beside this version, for `AdmissionHistory`; earlier versions are no
  longer accepted.

## 0.2.1-alpha - 2026-12-08

### Changed

- Requires the latest minor of each dependency (`doctrine/dbal` 4.6), and of each development requirement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `symfony/event-dispatcher-contracts` 3.8).
- A scan sent without `id` is recorded under a UUID v7 drawn by `phil/checkin` (36 characters in lowercase) instead
  of 32 hexadecimal digits; identifiers drawn by the devices are unchanged.

## 0.2.0-alpha - 2026-11-18

The identifiers of the check-in table compare byte by byte on MySQL and MariaDB. See
[Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Changed

- On MySQL and MariaDB, `DoctrineCheckInLedger::configureSchema()` gives `id`, `credential_id`, `checkpoint` and
  `device` of `phil_checkin_scan` the `utf8mb4` character set and the `utf8mb4_bin` collation, given the connection's
  platform. PostgreSQL and SQLite keep their default, which compares bytes already.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, the attendance of a credential was folded with
  the rows of a credential that differed from it only by case: one holder's entries and last direction decided the
  other's admission, and the unique key of the credential and sequence refused the other's first scan.

## 0.1.1-alpha - 2026-11-14

### Added

- The rules of `rules.checkpoints` are listed to Symfony's expression collector by the service
  `phil_checkin.expression_language`, tagged `expression_language.compiled` with the four variables a rule reads:
  `bin/console lint:expressions` checks them, and outside of debug mode the cache warmer compiles them.
- `CheckpointRules::check()`: a rule kept by the application, checked when it is saved with the expression language
  the rules are evaluated with.

## 0.1.0-alpha - 2026-11-13

### Added

- `PhilCheckinBundle` and the `phil_checkin` configuration: the endpoints turned on, the clock, the store of
  check-ins, the Doctrine connection, the catalog, the policy, the admission rules and the bounds of offline devices,
  among them the strength a code needs to be carried by a manifest, 64 bits by default.
- `CheckinServices`: the services tagged `phil_checkin.credential_resolver` asked together, a `CredentialResolver` of
  the application tagged by autoconfiguration; the policy; the rules, each checked when the container compiles; the
  desks of the checkpoints; the synchronisation over the catalog named, or over the services tagged
  `phil_checkin.credential_catalog`, which autoconfiguration tags; the ledger aliased as `CheckInLedger`.
- `CredentialCatalogs`, the tagged catalogs asked together in their order, and `CredentialCatalogPass`, which turns the
  offline services off when no catalog is named or tagged: a module plugs its admission in — tickets, registrations,
  memberships — with one service that is both a resolver and a catalog, configured by nobody.
- Admission rules in Symfony's ExpressionLanguage: `AdmissionRules` and `CredentialAttributes`, the contracts of the
  rules and of what they read; `ConfiguredAdmissionRules`, `NoCredentialAttributes`; `CheckpointRules`, which
  evaluates a rule on `credential`, `attributes`, `checkpoint` and `now`, refusing on any error; `RuledCredentials`,
  which closes the checkpoint to a credential its rule refuses and leaves it out of the manifest; `CheckpointDesks`,
  the desk and manifest issuer of a checkpoint, the rule applied to entries only.
- `CheckInRecorded`: each scan the endpoints record, online or from a journal, dispatched to the application's event
  dispatcher with its identifiers, direction, outcome and conflict.
- `DoctrineCheckInLedger`: the check-ins in the table `phil_checkin_scan`, keyed by scan and unique by credential and
  sequence, the attendance folded by two queries for any number of credentials; `CheckInSchemaListener` adds the
  table to the schema the ORM generates.
- `CheckinController` and `config/routes.php`: the scan, manifest and synchronisation endpoints on the desks of the
  checkpoints, answered only when turned on, to the desk controller of the site, on a checkpoint the application's
  security grants `PHIL_CHECKIN_SCAN`, never cached, with their errors as `{"error"}`, `weak_codes` for a manifest of
  codes too weak to travel with its key.
- `CheckinRequest` and `CsrfProtectionPass`: the controller's header, fetch metadata and the stateless CSRF token
  `phil_checkin`, listed among FrameworkBundle's; a container without CSRF protection stops with what to change.
- `DeskConfig` and `Routes`: the configuration of the desk controller for a checkpoint.
- The Stimulus controller `checkin-desk`: codes from a field or from `phil-checkin:code`, the result announced and
  dispatched as `checked`, each device offline on its own without a relay on the site, decisions from a manifest
  found by the HMAC-SHA256 of the code with WebCrypto, codes it does not hold offered to the page by
  `phil-checkin:lookup`, the attendance answered online kept for offline, a journal sent once online and applied again
  to a fresh manifest, labels in English and French, loaded on the pages that use it (`"fetch": "lazy"`); its
  stylesheet, both served by AssetMapper through its own extension.
- The device's store: IndexedDB, then `localStorage`, then the memory of the page; the manifest written once and each
  scan in one transaction; a write refused said to the staff; what `localStorage` kept moved to IndexedDB once it
  opens, a journal joined scan by scan; its limits documented.
- The browser test of the desk in Chrome with Panther: online, offline from IndexedDB, synchronised once back; the DOM
  test of the controller under Node's test runner.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
