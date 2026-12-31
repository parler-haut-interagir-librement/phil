# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/certificates-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.0-alpha.

**When upgrading:** if the application registered an exporter or an eraser of its own under the module name
`certificates`, remove it: phil/privacy-bundle refuses two modules of one name.

### Security

- With `phil/privacy-bundle` 0.6.4 or later, the certificates of a member and their activities of continuing education
  are part of their access and erasure requests; they were missing from both, and an erasure reported done left the
  public page of a certificate with the name of its holder. The erasure closes the pages, empties the rows and deletes
  the activities. See [Personal data](doc/courses-and-awarding.md#personal-data).

### Added

- The port `MemberRecords`, which reads and erases everything kept about a member.

### Fixed

- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.4.1-alpha - 2026-12-29

### Changed

- Requires `phil/paged-media-bundle` 0.4, the minor version released with it, and no earlier one.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/certificates.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.

## 0.4.0-alpha - 2026-12-26

### Added

- `Listing` and the command `phil:certificates:listing`: a certificate is taken off its course's public page at the
  request of its holder, with those it renews and that renew it, or put back.
- `phil:certificates:revoke` names the certificates that renew the revoked one and are still valid; `--with-renewals`,
  or `Revocation::revokeWithRenewals()`, revokes them too.

### Changed

- The addresses signed in credentials and printed on certificates name the origin of `phil_open_badges.issuer.id`, or
  `phil_open_badges.public_origin`. If the register is served on another address than the issuer's profile, set that
  option.
- `CertificateRepository::listed()` and `countListed()` leave out the revoked certificates; a repository of your own
  does the same.

### Fixed

- A certificate's page and PDF keep the name the course had when it was awarded: a revision of the course rewrote it on
  every certificate already given. A template that overrides `certificate.html.twig` shows `courseName` instead of
  `certificate.course.name`.
- The page of a course no longer lists nor counts the revoked certificates, which nothing there told apart.

### Security

- The addresses of the course and of the status list signed in a credential, and the one printed with the QR code, no
  longer come from the `Host` header of the request, which a visitor chooses when `framework.trusted_hosts` is not set.
- Requires `phil/open-badges` 0.7.0-alpha and `phil/open-badges-bundle` 0.2.0-alpha, their latest security releases;
  earlier versions are no longer accepted. The credentials issued before verify as they did.

## 0.3.7-alpha - 2026-12-22

### Changed

- A test holds the page of the register to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Fixed

- The continuing education gathered up to now is counted to the second around a change of time, when the clock runs in a
  timezone that has one: it was an hour off.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/open-badges-bundle` 0.1.11-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.6-alpha - 2026-12-18

### Security

- Requires `phil/open-badges` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/open-badges-bundle` 0.1.10-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/paged-media-bundle` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.5-alpha - 2026-12-16

### Security

- A certificate's page in the public register no longer shows the code of an unlisted certificate it renews or that
  renews it: the code is what gives access to a certificate, and showed on the page of the other one. The page shows
  the certificate it renews, and the one that renews it, only when that one is listed; the template receives them as
  `renews` and `renewal`, and no longer reads `certificate.renews`.
- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/serializer` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/serializer` `CVE-2026-149609` (high), `CVE-2026-149611` (high),
  `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high), `CVE-2026-149615` and `CVE-2026-149636`.
- Requires `phil/open-badges` 0.5.2-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/open-badges-bundle` 0.1.9-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/paged-media` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/paged-media-bundle` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/qr-code` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.4-alpha - 2026-12-08

### Security

- Requires `phil/open-badges` 0.5.0-alpha, which requires `web-token/jwt-library` 4.3.1 or later, the release that fixes
  three advisories; earlier versions are no longer accepted.
- Requires `phil/qr-code` 0.1.2-alpha, which checks the addresses of an email content with `phil/email-address`; earlier
  versions are no longer accepted.
- Requires `phil/open-badges-bundle` 0.1.7-alpha, which no longer accepts the versions of `phil/open-badges` before its
  security fix; earlier versions are no longer accepted.

## 0.3.3-alpha - 2026-12-02

### Fixed

- Each plural of the catalogue `phil_certificates+intl-icu` (`course.validity`, `course.certificates`) names the
  category `one` beside its exact `=1`, as the plural rules of English and French ask for whole numbers and as a
  translation tool looks for; the text of `=1` stays, and `one` takes the singular.

## 0.3.2-alpha - 2026-12-01

### Changed

- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.

### Fixed

- The page of a course's certificates read `?page=` into `PageQuery` with `#[MapQueryString]` and
  `skip_invalid_attributes`: a value that is not a whole number (`?page=abc`, `?page[]=2`) shows the first page instead
  of answering 400, a page below 1 the first, and a page above 100 000 the 100 000th, so that the offset of the query
  stays bounded. A page past the last still shows the last.
- The labels that follow a count (`course.validity`, `course.certificates`) are ICU messages of the catalogue
  `phil_certificates+intl-icu`, given `{count}`: a count of 0 no longer makes the translator throw an
  `InvalidArgumentException`, which answered 500, and French puts 0 and a fraction in the singular, as its plural rules
  ask. A number is printed in the format of the locale (`1,000,000`, `1 000 000`). An application that overrides one of
  these keys moves it to its own `phil_certificates+intl-icu` catalogue, in ICU MessageFormat.

### Security

- Requires `phil/open-badges` 0.4.1-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/open-badges-bundle` 0.1.6-alpha, which reads the profile of an issuer only over HTTPS, after its
  redirects, and requires `twig/twig` 3.31.1 or later, and no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.
- Requires `phil/paged-media` 0.1.2-alpha, which puts a timeout on its calls to the vault, and no longer accepts the
  vulnerable versions of its own dependencies; earlier versions are no longer accepted.
- Requires `phil/paged-media-bundle` 0.1.2-alpha, which writes a job unreadable by the other users of the machine from
  its first byte, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.3.1-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.3.0-alpha - 2026-11-24

Instants are written and read in UTC, whatever the time zone of the process.

### Changed

- The PDF prints its dates in PHP's default time zone, as the register's pages do, rather than in the time zone of the
  instant it was given.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `doctrine/persistence` 4.2, …), and of each development requirement (`doctrine/doctrine-bundle` 3.4,
  `symfony/http-client-contracts` 3.8).

### Security

- The instants of the register — award, end of validity, revocation and reminder of a certificate, end of a course,
  completion of a learning activity — are written and read in UTC, whatever the time zone of the PHP process, as
  `datetime_utc_immutable`, and the queries of the reminders and of the credits pass their instants with the same type:
  a web server, a command and a worker in different time zones read the same instant, and an end of validity can no
  longer move by a few hours. The SQL type does not change; a database written outside UTC is converted once
  ([Upgrading from 0.2](doc/installation.md#upgrading-from-02)).

## 0.2.2-alpha - 2026-11-18

The keys of the register compare byte for byte on MySQL and MariaDB. See
[Two awards at once](doc/courses-and-awarding.md#two-awards-at-once).

### Changed

- It accepts `phil/open-badges` 0.4 beside 0.2 and 0.3.

### Security

- On MySQL and MariaDB, the code, the holder and the completion of a certificate, the slug and the completion source of
  a course, and the member and the source of a learning activity take `utf8mb4_bin`, by `BinaryKeysListener`: the
  default collation, which folds case and accents, let the member `Alice` read the certificates and the activities of
  `alice`, and refused a second completion that differed from the first by its case. An existing schema needs the
  migration that `doctrine:migrations:diff` writes.

## 0.2.1-alpha - 2026-11-17

### Changed

- It accepts `phil/open-badges` 0.3 beside 0.2.

## 0.2.0-alpha - 2026-11-15

`CertificateRepository` gains a method, and the schema two columns.

### Added

- `CourseCompletions`, the port a course system answers: whether a member completed a course, as the opaque
  identifier of that completion or `null`; registered by the application under the interface, none by default.
- `Course::$completionSource`, the key of the course in the system its completions are asked of, given to
  `Course::define()` and `Courses::define()`, changed by `changeCompletionSource()`, kept by `revise()`; `OpaqueId`,
  the rules of such keys and identifiers.
- `Certificate::$completion`, the identifier of the completion it was awarded on, kept as its evidence; one
  certificate for each completion of a course.
- `Awarding::award()` asks `CourseCompletions` for a course that names a completion source, under the lock of the
  status index, and refuses the award with `CertificateRefused` without a holder, without a source configured, without
  a completion or for a completion already awarded; `Awarding::awardOnCompletion()`, for a listener of the
  application's own completion event, gives back the certificate already awarded on the completion instead.
- `phil:certificates:course --completion-source`, `phil:certificates:award --on-completion` and the completion printed
  by the award and by `phil:certificates:status`.
- The documentation page [Completion sources](doc/completion-sources.md).

### Changed

- `CertificateRepository::findByCompletion()`: a repository of the application's own implements it. The tables gain
  `phil_certificates_course.completion_source` and `phil_certificates_certificate.completion`, nullable, with a unique
  index on the course and the completion; a generated migration adds them.
- `phil/open-badges` 0.2 is required, the version that signs and verifies through `web-token/jwt-library`, and
  `phil/open-badges-bundle` 0.1.1.

## 0.1.0-alpha - 2026-11-14

### Added

- `Course`, a course or a training known by its slug, with its description, the narrative of its criteria, its
  `PassCriteria` — a minimum score, a minimum of minutes, modules to complete —, its validity in months and the image
  of its badge, the credits of continuing education its recertification asks for and the moment it ends; retired and
  reopened.
- `Certificate`, awarded for a course: its `VerificationCode`, the name printed on it, its period of validity, its
  status index, the signed credential, whether it is listed, its holder by the member's stable identifier and the
  certificate it renews; never valid past the end of its course; revoked once, with a reason; its `CertificateStatus`
  valid, expired or revoked, an expired certificate keeping its status bit clear; the days left before its end and the
  moment its holder was last reminded.
- `Courses`, which defines, revises, retires and reopens courses; `Awarding`, which checks an `Attainment` against the
  criteria and awards the certificate with an Open Badges credential signed as `phil/open-badges-bundle` is configured,
  the recipient's e-mail address or URL kept only as a salted hash, the status index taken and the certificate stored
  under a lock of `symfony/lock` when there is a lock factory, the award started again, three times at most, when the
  storage finds its index taken (`StatusIndexTaken`); `Awarding::recertify()`, which awards a certificate linked to
  the one it renews, to the identity the first was issued to, by the credits of continuing education its holder
  gathered since or by an attainment, valid from the end of the first when that end is to come; `Revocation`.
- `ExpiryReminders`, which dispatches `CertificateExpiring` once for each threshold of `reminders.days` a certificate
  reaches before its end, neither revoked nor renewed, by pages and up to a limit per run.
- `LearningActivity`, `Credits`, `MemberId` and `Period`, and `ContinuingEducation`, which records the activities of
  continuing education of each member — once for each source —, removes, lists and sums them over a period and toward
  a course, and gives a holder's progress toward its recertification.
- `CertificateAwarded`, `CertificateRenewed` and `CertificateRevoked`, dispatched once the certificate is stored,
  carrying its identifier, its code and its course's slug, and the certificate renewed; `CertificateExpiring`, with the
  days left; `LearningActivityRecorded`, with the activity's and the member's identifiers.
- `StatusListLayout` and `CertificateStatusLists`: the status indexes split into lists of a fixed size, published by
  `phil/open-badges-bundle` with the revoked certificates' bits set; other lists asked of the application's own.
- `CertificatePdf`: the certificate drawn on a landscape page with the native writer, its texts translated, a QR code of
  its page in the register, the signed credential embedded by Gotenberg's `attach` step as a PDF/A-3 associated file of
  relationship `Data`, the PDF repaired to PDF/A-3b when asked, and an optional signature; each print names the subject
  `certificate`, which a site that checks the licenses of its prints lets through by its own configuration.
- The register's routes: the open courses and a lookup by code, each certificate's page with its status, its PDF and
  its credential — gone once revoked —, each course's page with the certificates listed, paginated; unlisted
  certificates are not indexed; the certificates a certificate renews and that renew it, a course's end and the
  credits of its recertification; in English and French.
- The Doctrine mapping of courses, certificates and activities of continuing education and their repositories, behind
  `CourseRepository`, `CertificateRepository` and `LearningActivityRepository`, the credits summed by the database,
  the entity manager reset through the `doctrine` registry when a certificate's index is taken; `CertificateUrls`, the
  URLs a certificate points to.
- The commands `phil:certificates:course`, which defines or revises a course, `phil:certificates:award`,
  `phil:certificates:recertify`, `phil:certificates:revoke`, `phil:certificates:status` (text or JSON),
  `phil:certificates:export`, which writes the signed credential alone for a validator or a wallet,
  `phil:certificates:remind`, `phil:certificates:credit`, which records or removes an activity, and
  `phil:certificates:credits` (text or JSON).
- The configuration `phil_certificates`: the clock, the lock factory, the thresholds of the reminders, the status
  lists, the page size, fonts, embedding, archival profile and signature of the PDF, the register's layout; the
  bundles it builds on checked when the container is built.
- The documentation in `doc/`, one file per topic, indexed by the README, with where 1EdTech conformance testing
  stands, how to verify a certificate today, the procedure of validation against 1EdTech's conformance validator, and
  an offline check of the exported credentials' shape against what Open Badges 3.0 describes, without any file of
  1EdTech.
- The fuzz target `verification-code`, the benchmark `CertificatesBench`, and an integration test of the PDF against a
  real Gotenberg.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
