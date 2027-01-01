# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/privacy-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.7.1-alpha.

### Changed

- The development requirements accept `phil/legal-notices` 0.3, the minor version its main branch opens, as well as 0.1
  and 0.2.
- The documentation of the consent covers ESI fragments and shared caches.

### Fixed

- A retention run logs each rule as soon as it ends. A run cut short, by a rule that failed or a lock that was lost,
  left no trace of what it had already purged. A rule that fails leaves a warning with its name and the class of the
  error.
- The `README.txt` of an export counts the sections of each file that hold something, and says so. It called them
  entries, and an empty list counted as one.
- The title of the preferences page says when a request is already in progress, as its alert does. A screen reader reads
  the title first.

### Security

- An account deletion that fails no longer keeps the others from being run. Any error but an incomplete erasure, such
  as an exporter that throws, stopped `phil:privacy:deletions`, and the sweep of Messenger without a transport; both
  read the 100 oldest requests only, so that 100 of them in failure held every later one for ever. Both now read all
  that is due, go on after a failure, reset the services after it, and report it at the end by the identifier of the
  request and the class of the error.
- The exports that have expired are deleted first, by the sweep and by `phil:privacy:deletions`. They were deleted last:
  a deletion that failed, or a transport that was down, kept the personal data of others past the time they were
  promised. A purge that fails does not hold the deletions, and is reported with them.
- `phil:privacy:anonymize` rewrites the binary columns of PostgreSQL. A `bytea` was skipped without a word, even under
  the rule `null`: the copy kept the personal data its report counted as gone, and a table with a binary key was not
  rewritten. A value no anonymizer reads now stops the run, and nothing is written.
- The limit per client of the requests without an account counts an IPv6 client by its /64 network. Each address was
  counted apart: one connection, which holds billions of them, could have the form send mail without a limit of its own.

## 0.7.0-alpha - 2026-12-26

### Added

- `StreamingExportArchive`, an `ExportArchive` that writes and reads an export piece by piece, by `write()` and
  `read()`. `EncryptedExportArchive` implements it: it seals chunks of 64 KiB with the secret stream of libsodium,
  bound to the reference, and authenticates a whole file before it gives its first piece. The exports sealed by an
  earlier version still open. An archive of your own that implements `ExportArchive` alone works as before.
- `SubjectExport::sections()`, `ExportPackage::stream()`, `ZipFile::file()` and `ZipFile::end()`: the archive of an
  access answer, one module at a time.

### Changed

- The export written before an account is erased goes to the archive as each module answers: it takes the memory of the
  largest module, not that of every module and of the archive together.
- The `README.txt` of an export archive is its last file: it counts what the others hold.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- The account deletions reach their erasure: `EncryptedExportArchive` takes the identifier of a request, a UUID, as a
  reference. It accepted only the 32 characters of the identifiers written before 0.5.0, so that the export of every
  deletion failed and nobody was erased. **Run the migration** `doctrine:migrations:diff` writes: `export_reference`
  of `phil_privacy_account_deletion` holds 36 characters, and `idempotency_key` of `phil_privacy_erasure_step` 101.
- The SQL of the tables in the documentation has identifiers of 36 characters.
- An export is readable by its owner alone from its first byte: `EncryptedExportArchive` writes it to a `0600`
  temporary file, checks it, then gives it its name. The file, encrypted, had the mode of the process for a moment
  before it was narrowed. A write cut short is refused and leaves nothing.
- A purge removes the temporary files of the export directory a day old or more, left by a process killed while it
  wrote.

## 0.6.4-alpha - 2026-12-22

### Changed

- The development requirements take `phil/outbox-bundle` 0.3, the minor version published on 2026-12-18, and no earlier
  one.

### Fixed

- The lease of an erasure step lasts the time set around a change of time, when the clock runs in a timezone that has
  one: it was an hour off.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.6.3-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- Refuses `symfony/mailer` and `symfony/mime` before 8.2.2 when installed: the package runs them when the application
  has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no
  longer accepted. The advisories fixed: `symfony/mailer` `CVE-2026-149610` and `CVE-2026-151733`; `symfony/mime`
  `CVE-2026-149604` (high), `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`.

## 0.6.2-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core`,
  `symfony/security-http` and `symfony/workflow` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/security-http`
  `CVE-2026-149632` (high), `CVE-2026-149629`, `CVE-2026-151728` and `CVE-2026-151739`; `symfony/workflow`
  `CVE-2026-151742`.
- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.6.1-alpha - 2026-12-15

### Security

- `phil:privacy:incident-notice --output` creates the draft's file readable and writable by its owner only (`0600`)
  from the start, whatever the umask, then puts the draft in it whole; a file that appears between the check and the
  creation is refused too. Before, the draft was published with the mode the umask gives, `0644` most often, and made
  `0600` only after, a moment another local account could read it in (P-67 of the audit of 2026-12-13).

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.6.0-alpha - 2026-12-11

To update: nothing, unless the register of anonymizations is turned on; its table then comes with the next
`doctrine:migrations:diff`. `PrivacySchedule` takes a third, optional frequency.

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`), for its hardening of the requests the components answer; earlier
  versions are no longer accepted.

### Added

- The register of anonymizations of the Québec *Regulation respecting the anonymization of personal information*
  (chapter A-2.1, r. 0.1, section 9), off by default (`anonymization_register.enabled`): the port
  `AnonymizationRegister`, the table `phil_privacy_anonymization` (`PrivacyTables::ANONYMIZATIONS`), and
  `phil:privacy:anonymization` and `phil:privacy:anonymizations` to record and print each line — the information, its
  purposes (section 3), the qualified person who supervises the process (section 4), the techniques and measures
  (section 6), the dates of the analysis of the re-identification risks (section 7) and of its reassessments
  (section 8). A line without an analysis is shown as not anonymized; the next reassessment comes `reassess_every`
  (`P1Y`) after the last analysis, unless the line sets it; `--due` lists the reassessments that have come and fails
  when there is one. The schedule `phil_privacy` warns in the log about each reassessment due, at `reminder_frequency`
  (`1 day`). The bundle computes no risk. See [The register of anonymizations](doc/anonymization-register.md).
- The right to rectification. The preferences page has a section "Correct my information" that leads to the form of
  each module: a module lists its forms by implementing `RectificationLinks`, autoconfigured with the tag
  `phil_privacy.rectification_links` (`PhilPrivacyBundle::RECTIFICATION_TAG`), each a `RectificationLink` — its module,
  its label, a path of the site or an `http` or `https` address, a `javascript:` or protocol-relative address refused.
  The bundle changes nothing itself. See [Correct my information](doc/preferences.md#correct-my-information).
- The rectification of a person without an account, a third kind of request (`GuestRequestKind::Rectification`),
  offered once `guest_requests.rectification.to` names a mailbox or `guest_requests.rectification.inbox` a
  `RectificationInbox`: the link opens a page that asks what to correct, in 2,000 characters at most, and hands the text
  to the inbox. `MailerRectificationInbox` sends it at once to the mailbox, its `Reply-To` the verified address, with
  the date by which to answer (30 days); the text is never logged. Without either key, the form offers no rectification
  and refuses one. See [A rectification](doc/requests-without-an-account.md#a-rectification).

### Changed

- The documentation of the anonymization, of the retention, of the choice of a control and of the legal framework says
  that in Québec a copy made with `phil:privacy:anonymize` is not anonymized in the sense of section 23 of chapter
  P-39.1: it keeps its keys, stays personal information, at best de-identified, its leak is a confidentiality incident,
  and it never replaces destruction, the default way. See
  [In Québec, the copy is still personal information](doc/anonymization.md#in-québec-the-copy-is-still-personal-information).
- The drafts of the notices say who decides the notice to the holder of parental authority of a person under fourteen,
  and no longer list as missing the journal of an incident, added in 0.3.

## 0.5.0-alpha - 2026-12-08

To update: run the migration `doctrine:migrations:diff` writes, which widens the identifier columns of the tables to
36 characters; the rows already there keep their 32, and the links already sent stay valid. An application that builds
`ConsentController` itself, instead of the service the bundle wires, passes it `WithdrawnCookies` after the cookie
inventory. See [Upgrading to 0.5](doc/installation.md#upgrading-to-05).

### Added

- `path` and `domain` in the cookie inventory: the paths, `/` by default, and the domains, none by default, a cookie is
  set under; `DeclaredCookie::variants()` gives each place the browser may keep it.
- The page of the choices answers `{"granted": […]}` to `Accept: application/json`, `no-store`, for a tab that reads
  the choice again.
- `@PhilPrivacy/consent/sync.html.twig`: what `privacy_consent_banner()` renders where the person is no longer asked, a
  hidden element that carries the Stimulus controller, so that the page hears the other tabs.

### Changed

- Account deletions, consent proofs, requests made without an account, erasure requests and incidents are identified
  by a UUID v7 from `symfony/uid`, now required, in lowercase RFC 9562 form (36 characters, ordered by creation time)
  instead of 32 random hexadecimal characters: `Domain\Identifier` draws it and gives the pattern, which the
  `ID_PATTERN` constants of the five records now point to. The identifier columns of the tables hold 36 characters;
  a record written before keeps its 32 characters, still read, and so do the links already sent and the consent
  cookies already set. The two pages of a request take `Requirement::UUID` of the Routing component, or 32
  hexadecimal characters (`PrivacyRoutes::ID`).
- The JSON answer to a decision adds `forget`, the names the refused categories keep in local and session storage.
- `ConsentController` requires `WithdrawnCookies` after the cookie inventory, which breaks a constructor call of 0.4.
- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- Withdrawing a consent expired no cookie already set (art. 7(3) GDPR, Quebec's Law 25): the decision that takes a
  category back expires each of its cookies in every path and domain the inventory declares, and a cookie of a refused
  category the browser sends is expired as well; the session's and the other necessary cookies are left alone. The
  Stimulus controller removes what the refused categories keep in local and session storage. See
  [Withdrawing a consent](doc/consent.md#withdrawing-a-consent).
- A consent withdrawn in one tab left the others running what it refused: the decision is sent to every tab of the site
  through a `BroadcastChannel`, which reloads those where it withdrew a category, and a tab frozen or restored from the
  back-forward cache reads the choice again when it comes back.

## 0.4.3-alpha - 2026-12-02

### Added

- `Infrastructure\Testing\AssertsRawErasure`, with `PersonalColumns` and `PersonalValues`: the PHPUnit trait that reads
  the personal columns of an eraser's tables with Doctrine DBAL before and after `erase()`, past every filter and
  identity map, and fails on a value of the person still there, unless the report gives the store `Survives` or
  `AwaitsExpiry`. An eraser that only soft deletes a row fails it. The columns are named by the test, or read from the
  mapped `#[PersonalData]` properties of an entity. See [Testing](doc/testing.md#erasers-in-the-raw-rows).

### Security

- [Encrypted columns](doc/encrypted-columns.md#a-value-is-not-bound-to-its-row) say that `#[Encrypted]` of Symfony's
  KeyManagement component binds a value to its key and type, not to its row: a value copied to another row of the same
  column decrypts there. Data that must not change owner is sealed with its row's identifier as additional
  authenticated data instead. A test on SQLite pins that behaviour of the component; the development requirements add
  `symfony/key-management`, `symfony/doctrine-dbal-key-management` and `symfony/doctrine-orm-key-management` for it.

## 0.4.2-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/outbox` 0.3, the minor version of its main branch and no earlier one, so
  that the package installs on its own beside that package.
- The workflow `phil_privacy_account_deletion` no longer dispatches `workflow.announce`, which asked every guard of the
  transitions enabled after each transition, the application's included, with no one listening.
  `phil_privacy.account_deletion.workflow_announce: true` dispatches it again; every other event of `symfony/workflow`
  is dispatched as before. `DeletionWorkflow::create()` takes the flag after the dispatcher.
- `guest_requests.from` is optional: without it, the link of a request without an account takes the Mailer's global
  `From` header, `framework.mailer.headers.From`, so that the site names its sender once. `GlobalSenderPass` fails the
  build when the mailer sender has neither. `MailerGuestLinkSender` takes a `?string` sender.
- The schedule `phil_privacy` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_privacy` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock `scheduler_phil_privacy`
  of `lock.factory` when that service exists. The application's own `scheduler.schedules.phil_privacy` passes over these
  options; the doc says how to share the pool and the lock between hosts.

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.4.1-alpha - 2026-11-29

An export past its expiry no longer opens while it waits for the sweep.

### Security

- `EncryptedExportArchive::get()` reads the expiry in the file's name and returns `null` from it, before it opens the
  file: an export kept past `account_deletion.export_retention`, until the next sweep removed it, could still be read.
  The archive takes the bundle's clock as its third argument, the system clock by default.

## 0.4.0-alpha - 2026-11-25

Every key the bundle derives from the application secret is its HKDF-SHA-256 under a label of its own: the requests
without an account, the export archives and the consent cookies of 0.3 no longer open. See
[Upgrading to 0.4](doc/installation.md#upgrading-to-04) and the [Threat model](doc/threat-model.md).

The schema gets only the tables of the features the application uses with the table of the bundle as their store, and
the account deletions are on by default only with `symfony/security-bundle`: read the next migration
`doctrine:migrations:diff` writes, which drops the tables of the features that are off. See
[The tables](doc/installation.md#the-tables).

### Added

- `account_deletion.enabled`: null by default, the account deletions on when `symfony/security-bundle` is among the
  bundles of the kernel; true or false forces them, and true without the lock, the clock or a store fails the build
  with a `LogicException`.
- `incidents.enabled`: true by default; false takes out the register of incidents, its journal, the drafts of its
  notices and its commands.
- The parameter `phil_privacy.tables` (`PhilPrivacyBundle::TABLES`), the tables the schema listener adds, and
  `PrivacyTables::ALL`, every table of the bundle.

- `Domain\Secret\KeyDerivation`: the keys of the bundle, each the HKDF-SHA-256 (RFC 5869) of the application secret
  under the label of its usage, `phil_privacy.guest_request_store`, `phil_privacy.guest_requests.client`,
  `phil_privacy.guest_requests.address`, `phil_privacy.export_archive` and `phil_privacy.consent`.
- [Threat model](doc/threat-model.md): the assets, the keys and their labels, the trust boundaries, the threats and
  their defences, the risks left to the application.

### Changed

- `PrivacySchemaListener` adds only the tables of the features in use whose store is the table of the bundle: the
  account deletions, the proofs of consent while the consent page is there, the requests without an account, the
  register of incidents, the consent to tracked emails and the erasure workflow. `PrivacyTables::configure()` takes
  the tables to add as a third argument, all of them when it is null. The stores of the bundle that no feature uses
  are no longer registered.
- Without `symfony/security-bundle`, the account deletions, their workflow, handlers and command, and the table
  `phil_privacy_account_deletion` are absent unless `account_deletion.enabled` is true.
- The schedule `phil_privacy` keeps the retention when the account deletions are absent, and goes once it has neither.
- `GuestRequests`, `DbalGuestRequests`, `EncryptedExportArchive` and `ConsentToken` take their keys from
  `KeyDerivation` instead of an HMAC of a label keyed with the secret. The addresses of the requests without an account
  and the export archives sealed by 0.3 read as absent, a consent cookie signed by 0.3 reads as no choice, and the rate
  limits of requests without an account start again from zero.
- The per-client and per-address limits of requests without an account are keyed under two keys, one each, instead of
  one key and a prefix.

### Fixed

- The compiler pass that removes Messenger handlers runs before the one of
  `symfony/messenger`, which Symfony 8.2 registers in its own bundle at the default priority: the container no
  longer fails to build with a handler locator that names a removed service.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- The keys are derived by HKDF with one label per usage (RFC 5869), where the secret is the input keying material,
  instead of being the message of an HMAC keyed with a public label. An empty `kernel.secret` is refused with
  `InvalidPrivacyValue` instead of giving keys anyone can compute.

## 0.3.0-alpha - 2026-11-24

The erasure can run as a workflow, one step per module through phil/outbox-bundle,
`ErasureEffect::Anonymised` tells a skeleton judged non-identifiable from a pseudonymised record, and the register of
confidentiality incidents holds the eight paragraphs of section 7 of the Québec *Regulation respecting confidentiality
incidents* (chapter A-2.1, r. 3.1), keeps its corrections, is kept at least five years (section 8), and drafts in
Markdown the notices to the Commission, their follow-ups, and the notices to each person and in public (sections 3 to
6), which the person in charge reviews and sends, with a journal of the communications to a third party, the notices
put off for an investigation and the consultations of the person in charge (sections 3.5 and 3.7 of chapter P-39.1);
every `Sec-GPC` header of a request is read. See [Erasure as a workflow](doc/erasure-workflow.md),
[The register of incidents](doc/incidents.md) and [The drafts of the notices](doc/incident-notices.md).

To update: a `GuestRequestStore` of your own implements `retain()`. Code that reads the register's JSON, or the
rows of `RegisterEntry::toArray()`, finds `personal_data_left` added, and the Markdown register a column more. Review
the stores your erasers report as `Pseudonymised`: keep it for a pseudonym, a token or a keyed hash, which stay
personal data, and report `Anonymised` only for a skeleton someone judged non-identifiable. To turn the workflow on,
install phil/outbox-bundle on the connection of the bundle, route `EraseModule` to an asynchronous transport, set
`erasure_workflow.enabled: true`, and run `doctrine:migrations:diff`, or the SQL of
[The tables](doc/erasure-workflow.md#the-tables), for `phil_privacy_erasure_request` and `phil_privacy_erasure_step`.
For the register of incidents, run `doctrine:migrations:diff`, or the SQL of [The tables](doc/incidents.md#the-tables),
which adds nine columns to `phil_privacy_incident`, nullable or false by default so that its lines are kept, and creates
`phil_privacy_incident_revision` and `phil_privacy_incident_journal`. A fixed retention period shorter than five years
on `phil_privacy_incident` now fails the container build: raise it to `P5Y` or more. An `IncidentRegister` of your own
that also purges keeps at least five years from the discovery. Code that reads the JSON of `phil:privacy:incidents`
finds the new fields, and its Markdown ten columns more, a table of corrections and a table of the journal;
`phil:privacy:incident` prints the paragraphs a line still lacks. The logs lose the values under `email`,
`person_name`, `nickname`, `phone`, `ip` and `contact`, and every object of a context but a throwable: set
`log_redaction.personal_data_categories: []` to keep those keys, and log the value a line needs rather than its object.

### Added

- `log_redaction.personal_data_categories`, by default `RedactingProcessor::PERSONAL_DATA_CATEGORIES` — `email`,
  `person_name`, `nickname`, `phone`, `ip` and `contact`: each category of `#[PersonalData]` is a denied key of the
  log redaction, beside the `denylist`; `RedactingProcessor::fromConfiguration()` takes them, last and optional, and
  refuses a malformed category.
- Erasure as a workflow, `erasure_workflow` (`enabled`, `lease`, `operator_role`, `store`), off by default:
  `Application\Erasure\ErasureRequests`, which opens a request for every module of the erasure inventory or for the
  modules named, a module the inventory does not declare refused, and keeps the inventory's version on it; one
  `phil_privacy.erase_module` outbox record per module, written in the transaction of the request, carrying the
  request's identifier and the module's name, with the idempotency key `<request>:<module>`; one step per module
  (`pending`, `running`, `completed`, `needs_attention`), unique for the pair and leased to one worker, so that a
  message delivered twice or a request resumed never runs a finished module again; the request's state drawn from
  its steps (`running`, `needs_attention`, `completed`), and `failed` left to an operator.
- `Domain\Erasure\ErasureInventory`, `ErasureRequest`, `ErasureStep`, `ErasureProgress`, `RequestState`,
  `StepState` and `AttentionReason` (`retries_exhausted`, `unknown_module`, `subject_unavailable`).
- `Application\Contract\ErasureRequestStore` and `Infrastructure\Database\DbalErasureRequests`, over the tables
  `phil_privacy_erasure_request` and `phil_privacy_erasure_step` of `PrivacyTables`, which also purges the closed
  requests of the store `phil_privacy_erasure_request`; the SQL of both tables for MySQL, MariaDB and PostgreSQL in
  [The tables](doc/erasure-workflow.md#the-tables).
- `Application\Contract\ErasureMessages` and `Infrastructure\Outbox\OutboxErasureMessages`, which records the
  message of each module in the outbox of phil/outbox-bundle.
- `Application\Message\EraseModule`, `Handler\EraseModuleHandler` and `Exception\ModuleErasureFailed`, which names the
  request and the module, never the module's failure; `Infrastructure\Outbox\EraseModuleCodec`, which skips the
  record of a request that is gone, and `EraseModuleRelay`, which hands the message to the bus.
- `Infrastructure\Messenger\ErasureFailureListener`: on `WorkerMessageFailedEvent`, it waits while `willRetry()` is
  true, then marks the step and the request as needing attention; `ErasureRequests::replay()` and a message replayed
  from the failure transport bring the request back to running, and `ErasureRequests::fail()` closes it as failed.
- `Application\Contract\ExternalPersonalDataEraser`, tagged `phil_privacy.external_eraser`: the erasure sent to an
  external service with the step's stable idempotency key, the step ending only on `ErasureRequests::acknowledge()`.
- The progress of an erasure request, `phil_privacy_erasure_progress` at `/erasure/requests/{id}` and its `.json`,
  shown to the person, to a user granted `erasure_workflow.operator_role`, and for a request made without an account
  to the holder of its progress link's secret; anyone else gets a 404. `Infrastructure\Http\ErasureProgressController`
  and the templates `erasure/progress` and `guest/erasure_started`.
- `phil:privacy:erasure`: a request module by module, `--replay`, and `--fail --confirm`.
- `GuestRequests::erasesAsAWorkflow()`, `startErasure()` and `WORKFLOW_RETENTION`, and `GuestRequestStore::retain()`:
  with the workflow on, an opened erasure link opens an erasure request that keeps the identifier of the request made
  without an account, never the address, which the worker resolves through `GuestSubjects`; that request is kept, its
  link no longer opening it, until the erasure is closed or for 90 days at most.
- An optional `ErasureRequests` argument, last, for `AccountDeletions` and `GuestRequests`: the erasure stage of a
  deletion opens one erasure request under the deletion's identifier and closes the deletion once it completed.
- `ErasureEffect::Anonymised`, for a skeleton judged non-identifiable, and `ErasureEffect::leavesPersonalData()`;
  `personal_data_left` in the register's JSON and a column of its Markdown, and the effects that leave personal data
  marked by `phil:privacy:erase`.
- [Choosing a control](doc/choosing-a-control.md): which tool answers which problem and where it stops, tier 1 named,
  the token vault ruled out, the transparent encryption of the database server and the verification of backups.
- `MisconfiguredPrivacy::erasureLease()`.
- The paragraphs of section 7 of the Québec *Regulation respecting confidentiality incidents* (chapter A-2.1, r. 3.1) on
  `Domain\Incident\Incident`: `information` and `undescribedReason` (paragraph 1, never both), `occurredUntil` and
  `occurrenceApproximate` (paragraph 3), `discoveredUntil` (paragraph 4), `affectedApproximate` (paragraph 5),
  `riskAssessment` (paragraph 6), `publicNoticeAt` and `publicNoticeReason` (paragraph 7), each text at most
  `MAX_TEXT` characters and each period never ending before it starts; `missingParagraphs()`, which names the
  paragraphs a line does not answer yet, and `knownSince()`, the end of the discovery or its date.
- `Domain\Incident\PublicNoticeReason` (`increased_injury`, `excessive_hardship`, `no_contact_details`,
  `prompt_action`), the cases of section 6 of the regulation, and `replacesIndividualNotice()`, false for a public
  notice given to act quickly.
- `Incident::update()` corrects the summary and the dates of the discovery and of the incident, and empties by name a
  date or a number recorded by mistake (`clear`, `CLEARABLE`).
- `Application\Contract\IncidentHistory` and `Domain\Incident\IncidentRevision`: `DbalIncidentRegister` keeps what each
  field held before a correction in `phil_privacy_incident_revision`, in the transaction of the save, and purges it with
  its line.
- `Incident::MINIMUM_RETENTION` (`P5Y`, section 8 of the regulation) and `RetentionPeriod::lastsAtLeast()`: a fixed
  period shorter than five years on `phil_privacy_incident` fails the container build with a message that cites the
  section, and `DbalIncidentRegister::purge()` never removes a line known for less than five years, whatever the cutoff
  it is given.
- `phil:privacy:incident` takes `--discovered-until`, `--occurred-until`, `--approximate-occurrence`, `--information`,
  `--undescribed-reason`, `--approximate-affected`, `--risk-assessment`, `--public-notice`, `--public-notice-reason`
  and `--clear`, and names the paragraphs a line still lacks; `phil:privacy:incidents` prints every field,
  `missing_paragraphs` and the corrections, in Markdown and in JSON.
- `phil:privacy:incident-notice <incident> --to=commission|subject|public [--locale=fr|en] [--output=file]`: a draft
  in Markdown of the notice to the Commission (section 3 of the regulation), of the notice to each person (section 5)
  or of the public notice (section 6), filled from the register and from the organisation; each rubric the register
  does not know stays in place marked to complete and is listed after the draft. The draft goes to the standard output
  or to a new file readable by its owner only; nothing is sent, nothing is recorded, and the draft is never logged.
- `--follow-up`, with `--since`: the follow-up to the Commission of section 4, with the rubrics of section 3 corrected
  after the notice, read from `IncidentHistory`.
- `--to=public` refused for an incident without a public notice reason, with the three cases of section 6; the
  command reminds when the notice to each person is still owed, and the command that records the date of the notice.
- `Application\Incident\IncidentNotices`, `IncidentNoticeDraft`, `Exception\NoticeRefused`, and
  `Domain\Incident\NoticeRecipient`, `NoticeRubric` and `NoticeOrganisation`.
- `Application\Contract\NoticeOrganisationSource`, and `Infrastructure\LegalNotices\SiteIdentityOrganisation`, which
  reads the publisher, its registration and the privacy officer from the identity of the site of
  phil/legal-notices-bundle when it is installed.
- `Infrastructure\Twig\TwigIncidentNotice` and the templates `@PhilPrivacy/incident_notice/`, with their texts in
  French and in English in the domain `phil_privacy`.
- [The drafts of the notices of an incident](doc/incident-notices.md): sections 3 to 6 of the regulation, the rubrics
  filled and those left to complete, who decides and who sends.
- The journal of an incident (sections 3.5 and 3.7 of chapter P-39.1): `Domain\Incident\JournalEntry` and
  `JournalKind` (`third_party_communication`, `notice_deferral`, `deferral_lifted`, `officer_consultation`), numbered
  per incident from 1 and only ever added to; `Application\Contract\IncidentJournal`, implemented by
  `DbalIncidentRegister` over the table `phil_privacy_incident_journal`; `Application\Incident\IncidentJournalRecorder`
  (`record()`, `entries()`, `isDeferred()`), which refuses an unknown incident, an entry before the start of the
  discovery or ahead of time, a lift without a deferral in force, and a register without a journal, with
  `Application\Exception\JournalRefused`; `phil:privacy:incident-journal`, which adds an entry or prints the journal.

### Changed

- The comment of `ErasureEffect::Pseudonymised` says that the record is still personal data for whoever holds the
  link back, instead of a record without anything naming the person.
- `GuestRequestStore` has `retain()`.
- The documentation of `SubjectErasure` no longer shows a previous exception on `ErasureIncomplete`.
- `PrivacyTables::configure()` adds the columns it lacks to a `phil_privacy_incident` already in the schema, and
  creates `phil_privacy_incident_revision` and `phil_privacy_incident_journal`.
- `DbalIncidentRegister` takes the clock as an optional second argument, the clock of `pages.clock` in the container;
  its purge counts from the end of the discovery when it is a period.
- With `--id`, the summary given to `phil:privacy:incident` replaces the one the line had, and `--discovered` and
  `--occurred` correct its dates.
- `Incident::pendingNotifications()` counts a public notice given for a reason that replaces the notice to each person
  as that notice.
- [The register of incidents](doc/incidents.md) and [The legal framework](doc/legal-framework.md) cite sections 3.5 to
  3.8 of the *Act respecting the protection of personal information in the private sector* (chapter P-39.1) and
  sections 6 to 8 of the regulation, with the SQL of the tables for MySQL 8.4, PostgreSQL 17 and SQLite.
- `phil:privacy:incidents` prints the journal of each line, in a table of its own in Markdown and under `journal` in
  JSON, and the purge of `DbalIncidentRegister` removes the journal of a line with it.

### Fixed

- `ConsentContext::sendsGlobalPrivacyControl()` reads every occurrence of `Sec-GPC`, each split on its commas and
  trimmed: a browser that sent the signal in a second header, or in a list such as `Sec-GPC: 0, 1`, was asked for its
  consent and could have optional categories granted.
- Requires the latest minor of each dependency (`twig/twig` 3.31, `monolog/monolog` 3.13,
  `symfony/event-dispatcher-contracts` 3.8), and of each development requirement (`doctrine/orm` 3.8, `doctrine/dbal`
  4.6, `doctrine/persistence` 4.2, `symfony/dom-crawler` 8.2, …).

### Security

- `ContextRedactor` left an object of a context as it was: the formatter of Monolog wrote its public properties, or
  what it serialised to, and a message or a DTO of another bundle reached the log whole, personal data included. Any
  object but a throwable is replaced by its class name at any depth, and a case of an enum by its class and case.
- The log redaction denied no key by default: an address logged under `email` reached the log. The categories of
  personal data are denied by default.

## 0.2.0-alpha - 2026-11-20

The link of a request without an account points to `public_origin`, and the `prod`
environment refuses to boot, while those requests are on with the mailer sender, without it or
`framework.trusted_hosts`. See [Where the link points](doc/requests-without-an-account.md#where-the-link-points).

### Added

- `public_origin`: the canonical address of the site, such as `https://example.org`, that the links sent by email
  point to; `Infrastructure\Routing\GuestLinkOrigin`, which generates a link while the router's context names that
  origin and gives the request's context back at once, the origin and the links read by `phil/url`.
- `PhilPrivacyBundle::boot()` and `PhilPrivacyBundle::MAILED_LINKS`.
- `Application\Exception\AccountErasureIncomplete`, what `AdvanceAccountDeletionHandler` throws when an erasure
  fails: the identifier of the request and the names of the modules, without a previous exception.
- The documentation of a failure transport of the privacy messages, with a short retention and
  `messenger:failed:remove` once the request is closed, in [Deleting an account](doc/account-deletion.md).
- The Flex recipe in `recipe/0.2`: the bundle and `config/packages/phil_privacy.yaml`, with `public_origin` read from
  `APP_PUBLIC_ORIGIN`, null while it is unset, and a denylist of the logs.

### Changed

- In the `prod` environment, while `guest_requests` is on with the mailer sender, the bundle refuses to boot when
  neither `public_origin` nor `framework.trusted_hosts` is set. The origin is read when the kernel boots: one with a
  path, a query, a fragment or an IP address is refused, and `localhost` is accepted only in debug mode.
- `MailerGuestLinkSender` takes a `GuestLinkOrigin`, last and optional.
- `phil:privacy:erase` prints the class of a module's failure, and its message only with `-v`.
- The Rotation section of [Encrypting personal data at rest](doc/encrypted-columns.md) cites `rotate($scope)` of the
  data key store and `key-management:rewrap-data-keys`, and says that access to the KMS decrypts every column.

### Security

- The link of a request without an account was built on the `Host` header of the request: a request naming another
  host sent the person a genuine link to that host, and one click handed its secret over.
- Privacy: `ErasureIncomplete::after()` chained the exception of the first failing eraser as the previous exception,
  and `AdvanceAccountDeletionHandler` let it through to Messenger, which kept its message in the `ErrorDetailsStamp`
  of the envelopes sent to the retry and failure transports, and in its logs: a duplicate-key error could keep a
  person's address there after the erasure. Neither chains it any more.
- Privacy: `phil:privacy:erase` printed the message of a module's failure, which can quote the person's data.
- Privacy: the documentation advised rewriting encrypted values by loading and saving the entities. That encrypts
  nothing again, Doctrine's unit of work finding the decrypted values equal, and a master key removed afterwards
  destroyed the data still sealed under it. The advice is removed.

## 0.1.1-alpha - 2026-11-18

The locks of the export, the erasure and the retention run are renewed between their
steps, and the keys of the tables compare byte for byte on MySQL and MariaDB. See
[Locks and long work](doc/export-and-erasure.md#locks-and-long-work).

### Added

- `HeldLock`, a lock of `symfony/lock` renewed between the steps of a work, and `LockLost`, thrown when a renewal
  finds the lease expired, taken by another process, or unconfirmed by its store.
- An optional `HeldLock` argument for `SubjectExport::export()`, `SubjectErasure::erase()` and `RetentionRun::run()`,
  renewed before each module or purge order; under it, a lost lock stops the work before the next step, and is never
  counted as the failure of a module.
- An optional platform argument for `PrivacyTables::configure()`, given by `PrivacySchemaListener`.

### Fixed

- `GuestRequests`, `AccountDeletions`, `PersonalDataDownload` and `RetentionJob` renew their lock before each module of
  an export or an erasure, before each purge order, and before each write of a request or a place: a work that lasted
  longer than the lock's lifetime let a second worker take the expired lock and run the same export, erasure or purge
  at the same time. A work whose lock was lost stops before its next step, logs a warning without naming the person,
  and keeps the request at its last saved place for the worker that holds the lock now: `access()`, `erase()` and
  `of()` answer `null`, `advance()` the place read again, and `RetentionJob::run()` `null`.
- On MySQL and MariaDB, the identifiers, the people, the export references and the token hashes of the tables take
  `utf8mb4_bin`: the default collation, which folds case and accents, let the people `Alice` and `alice` share a
  deletion request and a choice about tracked emails. An existing schema needs the migration that
  `doctrine:migrations:diff` writes.

## 0.1.0-alpha - 2026-11-14

### Added

- `#[PersonalData]`, `DeclaredPersonalFields`, `PersonalField`, read through parents by `Lineage`.
- `ProcessingRegister`, `RegisterEntry` and `ProcessingActivity`: the register of processing, its activities drawn
  from the rules of the retention schedule that hold personal information, with their purpose, recipients, processors
  and location, its fields drawn from `#[PersonalData]`, and its gaps named: an activity without a purpose or a
  location, a field that names a rule the schedule does not hold.
- `DataSubject`, `DataCategory`, `ModuleName`, `ErasureReport`.
- `RetentionPeriod`, `RetentionRule`, `RetentionSchedule`, `PurgeOrder` and the enums; `Processing` and
  `Processor`, what a rule declares for the register of processing.
- `Denylist`, `UrlRedactor`, `CommandLineRedactor`, `ContextRedactor`. `UrlRedactor` matches every declared token
  path prefix with one pattern, the longest first, so the token of each is redacted whatever the order of
  declaration; `CommandLineRedactor` reads an option value in runs, without backtracking, so a 1 MB value is
  redacted and the rest of the string kept.
- `#[Anonymize]` and `#[AsAnonymizer]`, `DeclaredAnonymizations` and `AnonymizedField`.
- The `Anonymizer` contract, under `Domain\Contract`, `AnonymizationContext`, `AnonymizerOptions` and the
  `Anonymizers` registry, with thirteen built-in types: `email`, `firstname`, `lastname`, `name`, `phone`, `address`,
  `iban`, `date_shift`, `constant`, `null`, `hash`, `lorem` and `pattern`.
- `LocalePack`, `LocalePacks` and the packs `fr_CA`, `en_CA`, `fr_FR`, `en_US`, `en_GB`, `en_AU`, `de_DE` and
  `es_ES`, whose telephone patterns are fictional ranges only.
- `ColumnRule`, `AnonymizationPlan` and `DatabaseIdentity`.
- `PersonalDataExporter`, `PersonalDataEraser`, `RetentionScheduleSource`, `RetentionPurger` (ports), with every other
  interface of the bundle under `Application\Contract`.
- `SubjectExport`, `SubjectErasure` and `RetentionRun`, whose `orders()` says what a run would purge.
- `RetentionJob`, one run at a time; `ConfiguredRetentionSchedule`, the schedule of the configuration; the message
  `RunRetention` and `phil:privacy:retention` (`--confirm`). A job line without a purger stops a run before anything
  is purged.
- `AccountDeletions` and `DeletionWorkflow`: an account deleted in stages on `symfony/workflow`, with a delay during which
  it can be cancelled, an export, then the erasure, under one lock per person; `AccountDeletion`, `DeletionPlace`,
  `AccountDeletionBusy`; the identifier-only messages `AdvanceAccountDeletion` and `ProcessDueAccountDeletions`;
  `phil:privacy:deletions`; the schedule `phil_privacy`.
- `AccountDeletionStore`, `ExportArchive`, `ConsentProofs`, `CurrentDataSubject` and `DataSubjectUser` (ports);
  `DbalAccountDeletions`, `DbalConsentProofs`, `PrivacyTables`, `PrivacySchemaListener`, `EncryptedExportArchive`,
  `LoggedConsentProofs` and `SecurityCurrentDataSubject`; `UtcMoments`, every instant of the tables in a
  `datetime_utc_immutable` column, written in UTC in the platform's format and read back in that format only.
- Consent to cookies: `ConsentCategory`, `ConsentPolicy`, `ConsentChoice`, `ConsentState`, the signed `ConsentToken`,
  `ConsentRecorder`; a page and a banner on which refusing is as simple as accepting, working without JavaScript;
  the Twig functions `privacy_consent()`, `privacy_consent_pending()` and `privacy_consent_banner()`; the Stimulus
  controller, served by AssetMapper under `@phil/privacy-bundle` when AssetMapperBundle is registered; the Global Privacy Control; a dated proof of the version of the text; `Vary` on what reads a consent;
  the decision `grant`, which adds one category to those already granted.
- The cookie inventory: `DeclaredCookie`, `CookieStorage`, `CookieGroup` and `CookieInventory`, read from
  `config/privacy/cookies.yaml` at the build, each category checked against the consent policy, with the cookie of
  the consent declared by the bundle; the banner, the page of the choices, the cookie policy at
  `/privacy-choices/cookies` and the Twig function `privacy_cookie_policy()` drawn from it; `UndeclaredCookies`;
  `UndeclaredCookieListener`, which logs a response that sets an undeclared cookie, in debug by default; the test
  helper `AssertsDeclaredCookies`.
- Third-party frames held until consent: the Twig function `privacy_embed()`, which reads the address with `Url` of
  `phil/url`, an HTTPS address of a host name, and turns YouTube and Vimeo addresses into their players that write
  fewer trackers with `CookielessVideo`, with a preview served by the site, a button that grants the category and,
  with the Stimulus controller `embed`, one that loads one frame only.
- Exports as a ZIP archive with a readable `README.txt` and one JSON file per module: `ZipFile`, written without an
  extension, `ExportPackage`, `ExportReadme` (port), `PlainExportReadme` and `TwigExportReadme`. A member's download,
  the answer to a request without an account and the export before an account deletion are archives.
- A member's export and erasure from their preferences, on by default: `PreferencesController`, `PersonalDataDownload`,
  the confirmation by Symfony's sudo mode, and `PrivacyRights`: turning a right off takes a full written sentence and
  warns at every build and before every command; the `rights` keys and the documentation carry a `DANGER` caution.
- Access and erasure requests from people without an account, off until `guest_requests.enabled`: `GuestRequests`,
  `GuestRequest`, `GuestRequestKind`, `TooManyGuestRequests`; `GuestRequestStore`, `GuestLinkSender` and
  `GuestSubjects` (ports); `DbalGuestRequests`, which seals the address, `MailerGuestLinkSender`, which sends at once
  through the mailer's transports, and `EmailGuestSubjects`; `GuestRequestController`. A link proven by a single-use
  secret of 256 bits, of which only the hash is kept; a limit per client and one per address, keyed on a keyed hash;
  the same answer whether an address is known or not; a page that acts only through its form.
- The register of confidentiality incidents: `Incident`, `IncidentRegister` (port), `DbalIncidentRegister`, which
  answers for its store in a retention schedule, and the commands `phil:privacy:incident` and
  `phil:privacy:incidents`.
- Each member's consent to tracked emails, off until `email_tracking.enabled`: `EmailTrackingChoice`,
  `EmailTrackingConsents`, which answers `opens()` and `clicks()` for a member under the current version of the text and
  is the module `email_tracking` of the export and the erasure, `EmailTrackingStore` (port), `DbalEmailTrackingConsents`
  and the table `phil_privacy_email_tracking`; a section of the preferences page with one box per purpose, both
  unticked, and the route `phil_privacy_email_tracking`.
- `MountingRouteLoader`, which mounts the pages in front of the application's routes, and
  `@PhilPrivacyBundle/config/routes.php` for an application that mounts them itself.
- `AnonymizationTarget` (port); `AnonymizationRun`, `AnonymizationReport` and `ProductionGuard`;
  `AnonymizationRefused`.
- `DbalAnonymizationTarget`; `ConnectionIdentity`, which reads the identity the guard checks from a DBAL connection
  without connecting; `AnonymizationPlanReader`, which draws the plan from the ORM mapping, the `categories` and the
  `tables` of the configuration.
- `PhilPrivacyBundle`: the keys `log_redaction`, `retention_schedule_source`, `retention`, `account_deletion`,
  `consent`, `cookies`, `guest_requests`, `incidents`, `email_tracking`, `rights`, `pages`, `register`, `database` and `anonymization`;
  `CookieServices` and `GuestRequestServices`; the exporter, eraser, anonymizer and locale pack tags by autoconfiguration;
  `AnonymizationServices` and `DatabaseServicesPass`, which removes the database services when the connection is
  not a service.
- `RedactingProcessor`, wired from configuration and tagged `monolog.processor`.
- `phil:privacy:export`, `phil:privacy:erase` and `phil:privacy:register`, which fails with `--strict` while the
  register has gaps. `phil:privacy:export --output` creates
  its file `0600` whatever the umask, refuses an existing file unless `--force` is given, checks the write, and
  exits with a failure — removing the file it created — when it could not write the answer.
- `phil:privacy:anonymize` (`--dry-run`, `--strict`, `--seed`, `--confirm`).
- The documentation in `doc/`, one file per topic, indexed by the README; `doc/encrypted-columns.md` on encrypting
  personal data at rest with `#[Encrypted]` and `#[BlindIndexed]` of Symfony's KeyManagement component;
  `doc/email-tracking.md`; `doc/legal-framework.md`, the rules the bundle is built around and what its defaults do
  about each.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
