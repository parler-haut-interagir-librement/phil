# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/courses-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.11.0-alpha.

**When upgrading**: run the migration that the next `doctrine:migrations:diff` writes, or the statements of
`CourseTables::upgrade()`, before the new code, which reads two new columns and a new table; every row is kept. Then
erase again the people already erased: their enrollments are still there. An application with a store of its own, a
`CourseCheckout` or a template over the transcript has more to follow. See
[Upgrading from 0.10](doc/installation.md#upgrading-from-010).

### Security

- With `phil/privacy-bundle`, the module `courses_enrollments` gives a learner's enrollments, progress and requests for
  a second chance in an access request, and deletes them in an erasure, which left them. The name of who decided a
  request leaves it too. See [Privacy](doc/course-model.md#privacy).
- A training notice still in the queue is dropped when it is delivered if the learner was erased, completed the course
  or started another cycle: it wrote their identifier back after an erasure. Requires `phil/notifications-bundle` 0.10
  when installed.
- A SCORM activity gives no try past its limit: closing the page of the last one before its end, then launching the
  activity again, counted the failure and began another attempt all the same.

### Added

- `content`, `cmi5` and `scorm` take `previous_secrets`: after a change of secret, the addresses and tokens signed under
  a former one hold until they expire, instead of ending the sessions under way. See
  [Changing a secret](doc/security.md#changing-a-secret).
- `phil_courses_amount()`, the Twig function that writes an amount of credits as the locale does.

### Fixed

- The end of a SCORM session that could not be sent is sent again, as the page says: on its own, when the network
  returns, and as the learner leaves. The result was lost. An answer that is not the endpoint's, such as a sign-in page,
  no longer passes for a progress saved, and a commit past 60,000 bytes with accents is sent.
- Two requests that end the same SCORM session at once count one failure, and a late commit no longer opens it again:
  the second is refused. A `ScormAttemptRepository` of the application's own does the same with
  `ScormAttempt::follows()`.
- A course completed while the training run was under way stays completed: the reminder of that run erased the completion
  and its renewal date, then told the learner they were late.
- A renewal no longer forgets the work a learner started again under another assignment of the same course, and a
  completion later than the one renewed fulfils the new cycle.
- A training notice whose sending fails is sent by the next run, and no longer stops the run for the learners after it;
  the run ends in failure until then.
- The reminder of the last day follows the day of the site's time zone, also when the clocks change.
- A course completed again after its renewal is another completion for `phil/certificates-bundle`: it is awarded a
  certificate of its own, instead of the former one with its former date.
- A file of results imported again no longer counts its failures twice: each line already imported is left, and the
  command says how many. The files imported before this version are not known.
- `phil:courses:import-results` refuses a file whose first line lacks `learner`, `item` or `status`, or names a column
  twice, before it enrolls anyone.
- A course is sold one unit at a time: an order charged several, and enrolled its buyer once. Requires
  `phil/commerce-bundle` 0.9 when installed.
- The transcript page shows the day of each completion in the site's time zone, the same in its `datetime`, and writes
  the credits as the locale does.
- The documentation says what a dissolved group and a change of `ceu_hours` do to what came before.
- The documentation installs the recipes of the kit one at a time, and says that `symfony/http-client` is needed: its
  command named several at once, which `ux:install` refuses.
- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

### Changed

- **Break**: `EnrollmentRepository` gains `restart()`, `removeOf()`, `claimImport()` and `releaseImport()`, and loses
  `removeProgresses()`; `RetryRequestRepository` gains `ofEnrollments()` and `forgetDecider()`; `AssignmentRepository`
  gains `claimNotices()` and `returnNotices()`, and its `replaceObligation()` refuses a reminder over a completed
  obligation, and a renewal over one that is not.
- **Break**: `Enrollments::renew()` says whether it started the enrollment again, and leaves alone one that is not
  completed.
- `phil:courses:training` fails, and `RunTrainingHandler` throws, when a notice could not be sent.
- The development requirements take `phil/certificates-bundle` 0.5, its latest security release, and no earlier one.
- Refuses `phil/certificates-bundle` before 0.5, its latest security release, when installed.
- The development requirements accept `phil/audit-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

## 0.10.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, or the
statements of `CourseTables::upgrade()`, which bring the identifiers to `utf8mb4_bin` and keep every row; it stops if
two state documents of one activity differ by final spaces only. What the collation had confused stays to be repaired.
See [Upgrading from 0.9](doc/installation.md#upgrading-from-09). On PostgreSQL, there is nothing to run.

The ports of the stores changed, which matters to an application with a store of its own: `LearningRecordStore::store()`
and `saveState()` receive the launch session that writes, and `LaunchSessionRepository::add()`,
`ScormAttemptRepository::add()` and `LearningPathRepository::addEnrollment()` keep what is new, `save()` and
`saveEnrollment()` changing only what is there.

The unique indexes are already there under the same names on MySQL and PostgreSQL. If a migration that dropped them ran
on MySQL, remove the duplicates written since, then the next diff adds them back. On SQLite, the next diff, or
`CourseTables::upgrade()`, writes one migration that rebuilds the tables with their rows; until it runs, the former
constraints still refuse the duplicates.

### Security

- A request that runs while a learner's records are erased no longer writes them again: a statement, a state document or
  a SCORM commit locks its session or its attempt, waits for the erasure or is waited for, and is refused once its
  session or attempt is gone; a launch no longer brings back the session it closes, nor the end of a path an erased
  enrollment. Run the erasure again for the learners erased before, if a session of theirs may have been open.
- On MySQL and MariaDB, `ann` is no longer given the enrollments, the progress, the obligations and the transcript of
  `Ann`, and exporting or erasing the data of one no longer reaches the other's: these columns set no collation, so that
  they folded case and accents. `CourseTables` gives the learners, the assignees, who assigned a course and who decided
  a second chance the `utf8mb4_bin` collation, and `CourseTables::upgrade()` changes the tables already there.
- On MySQL and MariaDB, the catalogue of the unit `Sales` is no longer shown to the members of a unit `sales`, and the
  state document `bookmark` of an activity no longer replaces its document `Bookmark`: same cause, same collation.
- An assignee, a unit and a state document are never read under an identifier that differs by final spaces only, which
  `utf8mb4_bin` ignores: keeping the second of two such state documents throws `InvalidCourse`, answered `400`, and
  leaves the first as it is.
- The documentation showed how to create the tables without the ORM without giving the platform to
  `CourseTables::configure()`, which left every identifier in the collation of the server, those of the SCORM attempts
  included. `CourseTables::upgrade()` corrects these tables too.
- Refuses `phil/commerce-bundle` before 0.8: on MySQL and MariaDB, those versions took two orders whose numbers differ by
  case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Changed

- The development requirements take `phil/organizations-bundle` 0.6, the minor version its main branch opens, and no
  earlier one.
- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

### Fixed

- Two requests that write the same new state document at once no longer fail: the last one is kept.
- `doctrine:migrations:diff` no longer writes a migration that drops the unique indexes that keep an enrollment, a
  registration, a SCORM attempt, an enrollment in a path and the language of an equivalent course from being written
  twice, `uniq_phil_course_*`: every diff after the first did, and that migration removed them on MySQL and failed on
  PostgreSQL. The tables now declare them as unique indexes, which is how Doctrine reads them back.

## 0.9.0-alpha - 2026-12-26

### Changed

- **Break.** The learner is the actor of `courses.training.overdue_manager`, no longer the entry `learner` of its data:
  a template of the application that wrote `%learner%`, an identifier, writes `%actor%`, their name in the directory.
  Without a name, the title says “in your team”. It is an ICU message, which needs `ext-intl`.
- **Breaking**: requires `phil/elearning-packages` 0.3, whose `PackageArchive::read()` takes a second argument,
  `?int $maxBytes = null`: the archive of a `PackageOpener` of your own adds it.
- The development requirements take `phil/ux-kit-bundle` 0.11, the minor version released with it, and no earlier one.
- The development requirements take `phil/organizations-bundle` 0.5, the minor version released with it, and no earlier
  one.
- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- Refuses `phil/certificates-bundle` before 0.4, its security release, by a `conflict`.

- `NotificationsTrainingNotifier` and `TrainingController` take the site's time zone as their last argument.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements accept `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Fixed

- The due date of an assigned course was shown one day late in the notices, on the learner's page and on the manager's,
  for a site in UTC or west of it: a course to complete by January 20 read `2027-01-21`, and whoever trusted it was
  overdue. All three now show the last day to complete the course, in `phil_courses.timezone`, and `Obligation::lastDay()`
  gives it. When a course becomes overdue does not change. An application that replaced `training.html.twig` or
  `training_admin.html.twig` shows `status.obligation.lastDay(zone)` in place of `status.obligation.dueAt`.
- `phil:courses:assign` answers with that last day and the site's time zone, no longer with the midnight after it in UTC.

### Security

- The identifier of an erased learner no longer stays in the overdue notices of who assigned them a course. Those kept
  before the upgrade go with the purge of the notifications.
- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.
- Requires `phil/elearning-packages` 0.3.0-alpha, its latest security release, at least; earlier versions are no longer
  accepted. A manifest too large is refused before it is uncompressed, `tincan.xml` included (audit P-41).
- The files a SCORM manifest names are bounded by `import.limits.references`, 50 000 by default, and what resolving them
  reads by `import.limits.reference_bytes`, 16 MiB by default (audit P-87).
- Refuses `phil/audit-bundle` before 0.4.2-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.
- A CSV cell that starts with a line feed, or with one of the signs `=`, `+`, `-` and `@` in full width, which some
  spreadsheets read as the ASCII ones, is written after an apostrophe too: it could run as a formula.
- Refuses `phil/reporting-bundle` before 0.4.5-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.8.0-alpha - 2026-12-22

### Changed

- **Break.** The pages draw the `Select` recipe of `phil/ux-kit-bundle` where they drew `NativeSelect`, which the kit
  merged into it: install `select` in place of `native-select`. The control is the same `select`, under the `data-slot`
  `select`, its options under `select-option`.
- The development requirements take `phil/audit-bundle` 0.4, the minor version published on 2026-12-18, and no earlier
  one.
- The buttons of the outline and of the second chances take the `primary` and `danger` variants of the new Button
  of `phil/ux-kit-bundle`, which replace `default` and `destructive`.
- The development requirements take `phil/organizations-bundle` 0.4, the minor version released with it, and no earlier
  one.
- The development requirements take `phil/ux-kit-bundle` 0.10, the minor version released with it, and no earlier one.
- The page of a catalogue reads the enrollments and the completions of the learner together: it read them for each
  course. `Completions::completed()` answers for a list of courses, and the port `EquivalenceRepository` gains
  `memberships()`.
- A test holds the page of a catalogue to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.7.2-alpha - 2026-12-18

### Changed

- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.
- The development requirements take `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

### Security

- The erasure of a learner by `TrainingPrivacy` deletes the assignments made to them alone: their `assignee` column
  still named them, and the next run of the training gave them an obligation again. A test reads the raw rows of the
  paths and the training after an erasure, with `AssertsRawErasure` of `phil/privacy-bundle`.
- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- The files of a package named `.wasm`, `.mov`, `.csv` or `.srt` stay downloads, as `application/octet-stream` with
  `Content-Disposition: attachment`, each pinned by a test: they are left out of the table of the types served inline
  on purpose.

## 0.7.1-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.
- The development requirements take `phil/audit-bundle` 0.3 and `phil/money` 0.2, the minor versions published on
  2026-12-15, and no earlier ones.
- The development requirements take `phil/privacy-bundle` 0.6, `phil/reporting-bundle` 0.4 and `phil/ux-kit` 0.9, the
  minor versions published on 2026-12-11, and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/serializer` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/serializer` `CVE-2026-149609` (high), `CVE-2026-149611` (high),
  `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high), `CVE-2026-149615` and `CVE-2026-149636`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.7.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Added

- `AssignmentRepository::replaceObligation()` saves an obligation only while its row still holds the cycle and the
  reminders it was read with, and says whether it did. An implementation of the application's own adds it.

### Changed

- A run of the mandatory training notes each reminder and each renewal by `replaceObligation()` before it sends
  anything: when two runs act on the same obligation at once — two workers without a shared lock, a run Messenger
  delivers again —, only the one whose write lands sends the reminder, tells who assigned the course, dispatches
  `ObligationOverdue` or `ObligationRenewed`, and renews the enrollment. The enrollment is renewed after the obligation
  is saved, no longer before.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.6.1-alpha - 2026-12-08

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.
- The route of the content origin takes the course at the head of a file's path with `Requirement::UUID` of
  symfony/routing instead of its own expression: a file is now routed only under a course identifier that is a UUID of
  version 1 or 3 to 8 with its RFC 9562 variant, in lowercase, as `CourseId::generate()` draws it.

### Security

- The xAPI endpoints of `Cmi5Controller`, outside the application's firewall, read the whole body before its bound: the
  statements before `StatementBatch::MAX_BYTES` (1 MiB), a state document before `STATE_BYTES` (64 KiB). Both are read
  with `RequestBody::read()` of phil/safe-http, to one byte past the bound and no further, a `Content-Length` that
  declares more refused before a byte is read; the answers are unchanged, a `403` for the statements and a `413` for a
  state document.
- `ScormController::commit()` reads the commit with `RequestBody::read()`: a `Content-Length` past `MAX_BYTES` is read
  as text, so that a length too long for an integer is refused as well.
- Requires `phil/safe-http` 0.3.0-alpha, a development requirement and a suggestion until now.

## 0.6.0-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/notifications-bundle` 0.5 and `phil/reporting-bundle` 0.3, the minor
  versions of their main branches and no earlier one, so that the package installs on its own beside those bundles.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages of the catalogues
  read their query string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever
  `symfony/serializer` is installed.
- The page of a catalogue reads its query string into `Infrastructure\Http\CatalogueQueryString` with
  `#[MapQueryString]` and `skip_invalid_attributes`, then `CatalogueQuery::of()`: a value of the wrong type or not one
  of the values still reads as the default, and a page above 1 000 now reads as the 1 000th instead of the first.
- The schedule `phil_courses_training` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_courses_training` of Symfony 8.2, so that a worker
  that restarts resumes where the last one stopped, sends a missed run once, and runs under the lock
  `scheduler_phil_courses_training` of `lock.factory` when that service exists. The application's own
  `scheduler.schedules.phil_courses_training` passes over these options; the doc says how to share the pool and the lock
  between hosts.

### Removed

- `CatalogueQuery::fromQuery()`, whose reading of the query string `CatalogueQueryString` does.

### Security

- Requires `phil/elearning-packages` 0.2.2-alpha, which no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.5.0-alpha - 2026-11-29

### Security

- The files of the imported SCORM, cmi5 and xAPI packages were served on the content origin to anyone who knew a
  course's identifier. They are served only under a signed prefix, `<base URL>/<expiry>.<signature>.<launch>/<course>/`,
  that each launch gives: an HMAC-SHA256 of the course, the launch — the SCORM attempt, the cmi5 or xAPI session, or the
  enrollment without the run time — and the expiry, under a key derived by HKDF-SHA256 from `content.secret`, which
  defaults to `kernel.secret`, compared in constant time. A prefix holds `content.url_ttl` seconds, two hours by default.
  The relative addresses of a package inherit it; a forged, altered or expired prefix, or one of another course, is
  answered 404 as a missing file. The content security policy of the files names their signed directory instead of
  `'self'`.
- `ScormController::commit()` checked its limit of 2 MiB after reading the whole body when no `Content-Length` was
  sent, before the CSRF and attempt tokens. It reads the stream to one byte past `MAX_BYTES` and no further.

### Changed

- The launch URLs of the files of a package change: the route `phil_courses_content` is `/{prefix}/{path}`, and an
  address without a signed prefix is not found. `ContentUrls` takes a `ContentSignatures` after its base URL, and
  `ContentUrls::url()` the identifier of the launch after the course. A web server that served the storage directory
  itself no longer fits: the content origin is routed to the application.

## 0.4.0-alpha - 2026-11-26

### Added

- The SCORM run time answers whether a choice or a jump to a target is valid: `adl.nav.request_valid.choice.{target=…}`
  and `adl.nav.request_valid.jump.{target=…}` read `true` for an item an activity of the course was imported from, and
  `false` for any other target. The page hands the content the targets of the first 500 such activities,
  `ScormRuntime::MAX_TARGETS`, with the session; they are never kept with the attempt.
- The responses of `fill-in`, `long-fill-in` and `performance` interactions are checked by their format, in the browser
  and on the server, by the data model of phil/elearning-packages.
- A statement of another verb than `completed`, `passed` and `failed` about the xAPI activity launched — `mastered`,
  `experienced`, a verb of the authoring tool — moves the learner's progress through its result: `result.completion`
  true completes the activity, a boolean `result.success` passes or fails it, and a `mastery_score` decides success
  from its scaled score; without either, it moves nothing.
- A state document posted to the xAPI endpoint is merged as xAPI asks of JSON documents: the posted object is kept as
  written when there is none yet, else its properties are added to the JSON object kept, or replace those of the same
  name, at the top level; a `POST` of anything but a JSON object, or over a document that is not one, answers `400`, and
  the merged document is bounded to 64 KiB. A `PUT` still replaces the document whole.
- The import of an xAPI package notes the correct responses of its questions that name a component the question does
  not declare, from the reader of phil/elearning-packages.
- Catalogues of courses: `Catalogues`, a public catalogue shown to everyone, visitors signed out included, and the
  catalogues of the units of an organization, each shown to the learners the `LearnerUnits` port names for that unit;
  courses offered at the end or before another — 1 000 a catalogue at most —, moved and withdrawn, each open to
  self-enrollment or not, free or at a `CoursePrice`, with 10 tags at most; `browse()`, a page of 20 courses filtered
  by words, tag and price, sorted as placed, by title, the newest first or by price, a group of equivalent courses
  listed once in the learner's language, with where the learner stands in each — enrolled, completed or an equivalent
  course completed, mandatory for them —; `enroll()`, self-enrollment in a free course, `EnrollmentRefused` otherwise;
  `grantPurchase()`, the enrollment in a course paid for. `Catalogue`, `CatalogueEntry`, `CatalogueId`,
  `CatalogueAudience`, `CatalogueSort`, `PriceFilter`, `OfferedCourse`, `CatalogueQuery`, `CataloguePage`,
  `CatalogueItem`, the port `CatalogueRepository` and `DbalCatalogueRepository`, with the tables `phil_course_catalogue`
  and `phil_course_catalogue_entry`; removing a course removes its entries in the catalogues.
- `OrganizationsLearnerUnits`: with phil/organizations-bundle registered, the units of a learner and the units above
  them from its tree of units, in each organization the learner is a member of; the option
  `phil_courses.catalogues.units_below`, true by default, false to keep the catalogue of a unit to its own members; the
  option `phil_courses.catalogues.learner_units` names another `LearnerUnits`.
- The courses sold through phil/commerce-bundle, when it is registered: `CourseSellables`, the `SellableResolver` of the
  references of type `course`, `<catalogue>/<course>`, at the price of the course in that catalogue under the tax
  category `phil_courses.catalogues.tax_category`; `CoursePurchases`, which enrolls the customer of an order in its
  courses at each `OrderPurchased`; the port `CourseCheckout`, named in `phil_courses.catalogues.checkout`, which sends
  the learner to the application's cart, at an address of the site itself.
- The pages of the catalogues, `phil_courses_catalogues`, `phil_courses_catalogue` and `phil_courses_catalogue_enroll`,
  with the recipes `Button`, `Badge`, `Input` and `NativeSelect` of the kit, their texts `catalogue.*` in English and
  French, and the Twig function `phil_courses_price()`.
- The fuzz target `catalogue-query`, on the query string of a catalogue page, and the benchmark of a page of a catalogue
  of 500 courses.
- The documentation page catalogues.
- The completions of the transcripts as the training source of phil/reporting-bundle, when it is registered and the
  mandatory training enabled: `CoursesTrainingSource`, an activity for each completion of the period, its hours from
  the credits it granted — continuing education units at `phil_courses.reporting.ceu_hours` hours each, 10 by
  default —, its cost from the port `TrainingCosts` and `TrainingCost`, its unit from the port `TrainingUnits`; the
  options `phil_courses.reporting.enabled`, `currency`, `ceu_hours`, `costs` and `units`; `OrganizationsTrainingUnits`,
  the learner's unit from the tree of units of phil/organizations-bundle when it is registered;
  `TranscriptRepository::completedBetween()`, the completions of a span of time read row by row, and the index
  `idx_phil_course_transcript_completed` that `CourseTables::upgrade()` adds; the constant `Credits::CEU_HOURS`; the
  documentation page training reports.

## 0.3.1-alpha - 2026-11-25

### Changed

- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- The development requirements accept `phil/certificates-bundle` 0.3, `phil/notifications-bundle` 0.4 and `phil/ux-kit`
  0.6, the minor versions of their main branches and no earlier one, so that the package installs on its own beside
  those packages.

### Fixed

- The transcript page: the header cell of each row of totals, "Total", covers the first column only, the second
  cell is empty, so that no header cell of the table spans two columns.

## 0.3.0-alpha - 2026-11-24

xAPI packages are imported through the reader of phil/elearning-packages, courses follow each other in learning paths,
and one training given in several languages forms a group of equivalent courses. A minor version and not a patch: five
tables are added, and `Completions` answers the completion of an equivalent course and takes `Equivalences` as its
second argument.

### Added

- `ElearningXapiPackageReader`, the reader of xAPI packages on the `XapiCourseReader` of phil/elearning-packages: the
  `tincan.xml` of the archive read within the limits of the import, the IRI, title and description of the course
  activity in the language of the import, the launchable activities in the order of the package, the notes of the
  reading as the warnings of the import, its refusals as `PackageRefused`.
- Learning paths: `LearningPaths`, an ordered sequence of courses, each step required or not and waiting for courses
  placed before it — 100 steps and 50 prerequisites a step at most —, added at the end or before another step, removed
  from the path and from the prerequisites of the others; `enroll()`, which enrolls the learner in the path once, then
  in each course whose prerequisites they completed; `progress()`, with `PathProgress`, `StepStatus` and `StepState`;
  `advance()` and `completion()`. `PathCompletions` advances the learner's open enrollments in the paths that hold a
  course at each `CourseCompleted`, and completes a path once its required steps are.
- `LearningPath`, `PathStep`, `PathEnrollment`, `LearningPathId`, `PathEnrollmentId`, the events
  `LearnerEnrolledInPath` and `PathCompleted`, the port `LearningPathRepository` and `DbalLearningPathRepository`, with
  the tables `phil_course_path`, `phil_course_path_step` and `phil_course_path_enrollment`.
- `CertificatesCourseCompletions` answers a completion source `path:<identifier>` with the learner's enrollment in the
  completed path.
- `PathsPrivacy`: a learner's enrollments in paths in the access and erasure requests of phil/privacy-bundle, under the
  module `courses_paths`.
- Groups of equivalent courses: `Equivalences`, one course per language in a group — 50 courses at most, a course in
  one group at most —, `equivalents()` and `courseFor()`, the course of the learner's language by its tag, then by its
  primary language; `EquivalenceGroup`, `EquivalentCourse`, `EquivalenceGroupId`, `LanguageTag`, the port
  `EquivalenceRepository` and `DbalEquivalenceRepository`, with the tables `phil_course_equivalence` and
  `phil_course_equivalent`.
- The outline lists the other courses of the course's group, and the route `phil_courses_language`,
  `GET /{course}/language`, redirects to the course of the request's locale; the translation `outline.equivalents` in
  English and French.
- The documentation pages learning paths and equivalent courses.

### Changed

- An xAPI package is imported through `ElearningXapiPackageReader` when `phil_courses.import.xapi_reader` is null; a
  service named there replaces it.
- `Completions::completion()` answers, for a learner who did not complete the course itself, the earliest completion of
  an equivalent course; `Completion::$course` names the course completed. `Completions` takes `Equivalences` as its
  second argument.
- The completion of a course completes the obligations under its equivalent courses too, and a member reached by an
  assignment who completed an equivalent course starts completed; `Assignments` takes `Equivalences` as its last
  argument.
- A course without credits of its own grants those of the first course of its group, and a completion that fulfils no
  obligation while the transcript holds an equivalent course enters it without credits; `Transcripts` takes
  `Equivalences` as its last argument.
- Removing a course removes its steps in the learning paths and its place in a group of equivalent courses.
- The bundle is tested with phil/notifications-bundle 0.2 and 0.3.
- `CertificatesCourseCompletions` and `CourseController` take `LearningPaths` and `Equivalences` as their last
  argument.
- Upgrade: `CourseTables::upgrade()` creates the five tables of the learning paths and the equivalent courses; with the
  ORM, `doctrine:migrations:diff` writes the same migration. An application that implements `CourseRepository` removes
  the steps and the group membership of a removed course.
- The development requirements accept `phil/notifications-bundle` 0.3, `phil/privacy-bundle` 0.3 and `phil/safe-http`
  0.2, the minor versions of their main branches and no earlier one, so that the package installs on its own beside those
  packages.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `phil/elearning-packages` 0.2), and of each
  development requirement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, …). The dates of a row are read through the type provider of the connection, as
  DBAL 4.6 asks, instead of the static `Type::getType()`.

### Fixed

- `phil/elearning-packages` 0.2 is accepted beside 0.1: the package did not install beside the version published on
  2026-11-20.

### Security

- The SCORM attempt tokens and the cmi5 session tokens were the HMAC under `scorm.secret` and `cmi5.secret`
  themselves, `%kernel.secret%` by default, which other bundles keyed their own hashes with. `ScormTokens` and
  `Cmi5Tokens` derive their keys by HKDF-SHA256 under `phil_courses.scorm_token` and `phil_courses.cmi5_token`
  (`ScormTokens::USAGE`, `Cmi5Tokens::USAGE`). A session open at the update loses its token: the learner launches the
  unit again.

## 0.2.0-alpha - 2026-11-20

An ended SCORM attempt opens for review, the time allowed is enforced on the server,
the cmi5 records of a learner join the access and erasure requests, xAPI packages run as activities, and courses can be
assigned by a due date, reminded, renewed for a recertification, and credited in a transcript. A minor version and not
a patch: a commit that reaches the deadline of an attempt whose time limit exits now ends it, and a later one is no
longer kept; `LaunchSessionRepository` has two methods more and `EnrollmentRepository` one; `phil_course_scorm_attempt`
has two columns more and four tables are added; the format of an import is a `CourseOrigin`; and the bundle requires
phil/recurrence. The two new budgets of a manifest are options of the bundle, with the defaults of
phil/elearning-packages 0.1.2.

### Added

- The Flex recipe in `recipe/0.2`, whose configuration names `training.manager_role`; `recipe/0.1` keeps serving the
  versions 0.1.
- `phil_courses.import.limits.manifest_nodes` and `phil_courses.import.limits.manifest_depth`, the XML nodes of a
  manifest and the depth of its elements, passed to `PackageLimits`.
- The review of an ended SCORM attempt: `POST /{course}/activities/{activity}/review`, the route
  `phil_courses_review`, the form **Review the last attempt** of the outline beside a reached SCORM activity with an
  ended attempt, `Learning::review()` and `reviewable()`, `ScormActivity::review()` and `reviewable()`,
  `ScormRuntime::review()` and `reviewable()`. The content reads the data of the learner's last ended attempt in the
  mode `review`, without credit; no session is opened, the page is given an empty token and sends nothing, the activity
  page says so with a badge and its live region, and nothing is recorded.
- `ScormLaunch::$review` and `$remaining`, and the keys `review` and `remaining` of the state handed to the frame.
- `AttemptRefused::ended()`: a commit to an ended attempt is refused with `409`, whatever its token.
- The time limits of SCORM attempts: `TimeLimit`, the time of the manifest with its action, the activity's own
  `time_limit` setting in seconds — from 1 to 35 999 999, checked by `ScormActivity::settings()` —, or the shorter, the
  content handed that time and its action. The platform counts the seconds the sessions of an attempt run by its own
  clock, and ends the attempt at the deadline with the exit `time-out`; a commit later than `ScormRuntime::GRACE`
  seconds past it is not kept; a session left running, or an attempt suspended, past its deadline ends at the next
  launch; an attempt ended by its time and neither completed nor passed counts as failed.
- `ScormAttempt::$elapsed`, `$sessionOpenedAt`, `spent()` and `expire()`, kept in the columns `elapsed` and
  `session_opened_at` of `phil_course_scorm_attempt`.
- `CommitAnswer::$remaining` and `$timeUp`, and the keys `remaining` and `time_up` of the answers of
  `POST /courses/scorm/commit`; the Stimulus controller `scorm-runtime` commits at the deadline and stops once the time
  is up.
- `Cmi5Privacy`: the cmi5 launch sessions, statements, state documents and notes of the `satisfied` statements of a
  learner's registrations in the access and erasure requests of phil/privacy-bundle, under the module `courses_cmi5`;
  with a remote learning record store or the application's own, the export names the store, the records it keeps and
  the registrations, and the erasure reports it as surviving.
- `LaunchSessionRepository::ofEnrollments()` and `removeOfEnrollments()`; `DbalLearningRecordStore::statementsOf()`,
  `statesOf()` and `erase()`; `HttpLearningRecordStore::$endpoint`, without the credentials.
- The vectors of `tests/js/fixture/review.json`, run by the server and the browser alike, and the translations of the
  review and of the time up in English and French.
- The activity type `xapi`, `XapiActivity`, for the activities of xAPI packages: its settings `activity_id`, `url` or
  `path` and `query`, `launch_method` and `mastery_score`. `XapiLauncher` launches it with the parameters `endpoint`,
  `auth`, `actor`, `registration` and `activity_id`, the token of a session of its own given at once; the session
  still open is abandoned.
- `XapiStatements`, which receives the statements of an xAPI activity at the xAPI endpoint of cmi5, `XapiRules`, which
  checks them — the actor the learner of the session, a verb named by an IRI and never `voided`, an object that is an
  activity or a statement reference, the registration of the launch, a UUID identifier, a scaled score from -1 to 1 —,
  `XapiOutcomes`, which reads the completion, the success and the score of `completed`, `passed` and `failed` about
  the activity launched, with its mastery score, `XapiContext` and `XapiVerb`. The state documents of an xAPI
  activity belong to its `activity_id`.
- `StatementBatch`, the bounds of the body of a request to the statements resource, shared by cmi5 and xAPI.
- `LaunchUrl`, the parameters of a launch added to the URL of its content, before its fragment.
- The import of xAPI packages: an archive holding `tincan.xml` and neither `cmi5.xml` nor `imsmanifest.xml` is read by
  the `XapiPackageReader` port, named in `phil_courses.import.xapi_reader`, into an `XapiPackage` of `XapiLaunchable`
  activities, which `XapiPlanner` turns into a course of one module; without a reader, it is refused.
  `CourseOrigin::Xapi`.
- The mandatory training: `Assignments` assigns a course to a learner, a group or a unit by a due moment, reaches the
  members an `AssigneeMembers` adapter names — at most `phil_courses.training.max_members` —, enrolls them, gives each
  an `Obligation` and tells them; a member who completed the course already starts completed. `Assignment`,
  `AssigneeKind`, `ObligationState`, `TrainingStatus`, the learner's courses with `of()` and those overdue or due soon
  with `attention()`.
- `TrainingRun`, with `TrainingReport` and `TrainingSettings`: the new members of groups and units, the reminders before,
  on and after the due moment once a cycle, the person who assigned the course told once it is overdue, and the
  renewal of the recertifications; the obligations read a batch at a time. `ReminderStage`, `TrainingNotice`.
- Recertification: an assignment renewed after 1 to 120 months, its renewal read by phil/recurrence through
  `Recertification`, the next cycle due `phil_courses.training.renewal_grace_days` after it, the learner's enrollment
  starting again with `Enrollments::renew()`, `Enrollment::reopen()` and `EnrollmentRepository::removeProgresses()`.
- `RunTraining`, its handler, and the schedule `phil_courses_training` of Symfony Scheduler, every day at
  `phil_courses.training.run_at` in the site's time zone; `phil:courses:training` runs it from the console.
- The `TrainingNotifier` port and `NotificationsTrainingNotifier`, which sends the types `courses.training.assigned`,
  `due_soon`, `due`, `overdue`, `overdue_manager` and `renewed` through phil/notifications-bundle, identifiers only; the
  bundle declares them, with their templates in English and French.
- Credits in continuing education units or hours, `Credits` and `CreditUnit`, set with `Transcripts::credit()` or
  `phil:courses:credits`; `TrainingCompletions`, which completes the obligations then enters each completion in the
  learner's transcript, `TranscriptEntry`; `Transcript`, its totals, its array and its CSV, whose cells read as formulas
  are quoted.
- The pages `phil_courses_training` and `phil_courses_transcript` — as a page, `.json` and `.csv` — for the learner, and
  `phil_courses_admin_training` and `phil_courses_admin_transcript` for the managers who hold
  `phil_courses.training.manager_role`; `TrainingController` and the templates `training`, `training_admin` and
  `transcript`.
- `phil:courses:assign`, which assigns a course by the last day to complete it in the site's time zone.
- `TrainingPrivacy`: the obligations and the transcript of a learner in the access and erasure requests of
  phil/privacy-bundle, under the module `courses_training`; the transcripts survive an erasure with
  `phil_courses.training.keep_transcripts`.
- The events `TrainingAssigned`, `ObligationOverdue`, `ObligationRenewed`, `EnrollmentRenewed` and `CreditsGranted`.
- The tables `phil_course_assignment`, `phil_course_obligation`, `phil_course_transcript` and `phil_course_credits`;
  `AssignmentRepository`, `TranscriptRepository`, `DbalAssignmentRepository` and `DbalTranscriptRepository`.
- The configuration `phil_courses.training`, and the documentation pages xAPI activities, mandatory training, and
  credits and transcripts.

### Changed

- A commit that reaches the deadline of an attempt — its activity's own `time_limit`, or a time of the manifest whose
  action exits — ends the session and the attempt, and a commit later than 30 seconds past it is not kept.
- The commit of an ended attempt is refused with the message of `AttemptRefused::ended()`, still `409`.
- The content is handed the time allowed as the platform reads it: the shorter of the manifest's and the activity's,
  written as its version writes a time.
- Upgrade: `CourseTables::upgrade()` adds the nullable columns `elapsed` and `session_opened_at` to
  `phil_course_scorm_attempt`; with the ORM, `doctrine:migrations:diff` writes the same migration. The attempts kept
  before count their time from their next session.
- Upgrade: an application that implements `LaunchSessionRepository` adds `ofEnrollments()` and `removeOfEnrollments()`.
- The xAPI endpoint receives the statements of the sessions of xAPI activities through `XapiStatements`, and those of
  cmi5 through the rules of cmi5; `Cmi5Controller` takes `XapiStatements` as its last argument.
- `Cmi5Privacy` gives and erases the launch sessions and statements of the xAPI activities with those of cmi5.
- `ImportPlan::$format` and `ImportReport::$format` are a `CourseOrigin`, of the same values as the format of the
  package; `CourseOrigin::of()` names the origin of a format by its value.
- The bundle requires phil/recurrence.
- Upgrade: an application that implements `EnrollmentRepository` adds `removeProgresses()`; `CourseTables::upgrade()`
  adds the four tables of the mandatory training, and with the ORM `doctrine:migrations:diff` writes the same
  migration.

## 0.1.0-alpha - 2026-11-18

### Added

- Courses, modules and activities, kept through DBAL, with the activity types `page`, `link`, `scorm` and `cmi5` as
  adapters of the `ActivityType` port, collected by the tag `phil_courses.activity_type`.
- Enrollments, progress by activity, the requirement of each activity in the values of cmi5's `moveOn`, completion by
  course, and the events `LearnerEnrolled`, `ActivityProgressed`, `ActivitySatisfied`, `CourseCompleted`,
  `CourseImported` and `StatementRecorded`.
- `Completions`, which answers whether a learner completed a course, with the enrollment and the moment, by the rule
  that raises `CourseCompleted`; `CertificatesCourseCompletions`, the adapter of the `CourseCompletions` port of
  phil/certificates-bundle 0.2, registered when that port is installed.
- Releases on a date or a number of days after the enrollment, from midnight in the site's time zone, and courses of
  imposed order.
- Second chances asked for, granted, refused or answered by a waiver of the activity, each decision with the
  teacher's note; `SecondChances::review()` and `RetryReview`; the events `RetryRequested`, `RetryGranted`,
  `RetryRefused` and `RetryWaived`, the trail of phil/audit-bundle, and `phil:courses:retries` with `--grant`,
  `--refuse`, `--waive` and `--note`.
- The administration page of the second chances, at the routes of `config/admin_routes.php`: the requests waiting for
  a decision and the form that grants, refuses or waives with a note, for the role of `phil_courses.admin.role`, with
  a CSRF token, drawn with the recipes of the kit in English and French.
- The import of SCORM 1.2 and SCORM 2004 packages, sequencing, prerequisites and mastery scores kept for information,
  and the import of results from a CSV export with `phil:courses:import-results`.
- The import of cmi5 packages and course structures, with `phil:courses:import`: the tree of the blocks kept as
  `Block` — nested blocks, their order among the children of their parent and their identifiers —, each unit naming
  its innermost block, a unit whose `moveOn` is `NotApplicable` not required.
- The packages read by phil/elearning-packages within the limits of `phil_courses.import.limits`, its refusals given
  as `PackageRefused`, and its `PackageReader` registered as a service with those limits.
- cmi5 launches with their parameters, the fetch URL, the xAPI endpoint that checks statements against the rules of
  cmi5, the `LMS.LaunchData` and state documents, the `launched`, `abandoned` and `waived` statements of the
  platform, its `satisfied` statements of each block, innermost first, then of the course, once for each enrollment,
  named by the identifiers of the course structure and issued at the next outcome to an enrollment that lacks them,
  with the `BlockSatisfied` event, and the `LearningRecordStore` port with a store on DBAL.
- `HttpLearningRecordStore`, which sends the statements to a remote xAPI learning record store through the guarded
  client of phil/safe-http, configured under `phil_courses.cmi5.remote_lrs`, its failures given as
  `RecordStoreUnavailable` and answered `503` by the xAPI endpoint, the state documents kept local in
  `DbalLearningRecordStore`.
- `CourseTables::upgrade()`, the statements that bring the tables of an earlier schema up to date.
- The content of the packages, stored apart and served from the content origin with its content security policy.
- The pages — outline, activity, enrollment, second chance — drawn with the recipes `Button`, `Badge`, `Progress` and
  `Textarea` of the kit, in English and French.
- The configuration `phil_courses`, the Flex recipe, the fuzz target of the statements, and the benchmarks of the hot
  paths.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
- The SCORM run time: the Stimulus controller `scorm-runtime`, served by AssetMapper, frames the frame of the run time
  on the content origin, which holds the run-time API of SCORM 1.2 (`API`) or SCORM 2004 (`API_1484_11`), checks each
  call by the data model of phil/elearning-packages and frames the SCO; the commits go to `POST /courses/scorm/commit`,
  with `navigator.sendBeacon()` when the learner leaves, authenticated by a signed, short-lived attempt token and the
  stateless CSRF token of the courses, and checked again on the server.
- `ScormRuntime`, `ScormTokens`, `ScormLaunch` and `CommitAnswer`: SCORM attempts resumed after a suspension, attempted
  again after an ended one, each launch opening the next session; progress recorded once the content reports a
  completion or a pass, the whole outcome at the end of a session, a failure counted once the attempt ends; the mastery
  score, scaled passing score, completion threshold, launch data and time allowed of the manifest handed to the
  content; the navigation requests of SCORM 2004 followed to the next, previous or chosen activity, or the outline.
- `ScormAttempt`, `AttemptState`, `ScormAttemptId`, the `ScormAttemptRepository` port and `DbalScormAttemptRepository`,
  with the tables `phil_course_scorm_attempt` and `phil_course_scorm_data`, their keys in `utf8mb4_bin` on MySQL and
  MariaDB.
- `ScormController`, `ScormCommitPayload` and `ScormFrameController`, the routes of the commit endpoint and of the frame,
  the `ScormSessionEnded` event and the `AttemptRefused` exception.
- `ScormPrivacy`: the SCORM attempts and their tracking data in the access and erasure requests of
  phil/privacy-bundle, when it is installed.
- The configuration `phil_courses.scorm` — `enabled`, `token_ttl`, `secret` — and `phil_courses.content.application_origin`.
- `ContentUrls::runtime()` and `CourseRequest::isTrustedToken()`.
- The activity page of a SCORM session with the recipes `Badge` and `Button` of the kit, in English and French.
- The fuzz target `scorm-commit`, the benchmark of a commit, the tests of the scripts, and the documentation
  [SCORM run time](doc/scorm-runtime.md).
- A SCORM activity reports its own progress through the run time; the learner marks it done only when
  `phil_courses.scorm.enabled` is false.
- An imported SCORM activity is satisfied once passed when its item has a mastery score or a scaled passing score, once
  completed or passed otherwise.
- `CourseTables::configure()` takes the platform, which the schema listener gives.
- The content is framed by the application's origin and by the content origin itself, which frames the SCOs under the
  run-time API; `phil_courses.content.application_origin`, else the origin of `cmi5.actor_home_page`, names the
  application's origin.
