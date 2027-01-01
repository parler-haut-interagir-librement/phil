# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/upload-scan-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.5-alpha.

### Changed

- The development requirements accept `phil/media-bundle` 0.9, the minor version its main branch opens, as well as 0.8.
- The development requirements accept `phil/monitoring-bundle` 0.7, the minor version its main branch opens, as well
  as 0.6.

### Fixed

- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.2.4-alpha - 2026-12-26

### Security

- Refuses `phil/media-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.
- `FileInfected` and `FileFlagged` carried the name the sender gave as it came: a line feed forged a line in the log of a
  listener, and a direction mark showed `exe.png` for another file. The name of the events and of the quarantine, one of
  your own included, is now valid UTF-8 without control or formatting characters, 255 bytes at most. Requires
  `ext-mbstring`.

### Changed

- The documentation asks for ClamAV 1.5.5, or 1.4.7 on the 1.4 line, the security releases of 2026-11-18, and says how
  to update an image already downloaded.
- The development requirements accept `phil/monitoring-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

## 0.2.3-alpha - 2026-12-22

### Changed

- The development requirements take `phil/media-bundle` 0.7 and `phil/monitoring-bundle` 0.5, the minor versions
  published on 2026-12-18, and no earlier ones.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Security

- Refuses `symfony/http-kernel`, `symfony/routing` and `symfony/security-core` before 8.2.2 when installed: the package
  runs them when the application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/serializer` and `symfony/validator` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/serializer`
  `CVE-2026-149609` (high), `CVE-2026-149611` (high), `CVE-2026-149613` (high), `CVE-2026-149614` (high),
  `CVE-2026-151725` (high), `CVE-2026-149615` and `CVE-2026-149636`; `symfony/validator` `CVE-2026-151738` (high).

## 0.2.0-alpha - 2026-12-15

### Security

- `UploadScanner::inspectContents()`, through which `ScanningMediaStorage` and `phil/document-import-bundle` scan the
  bytes they keep, did not check the copy it scans: a buffer that could not be opened, or a write cut short, such as
  a temporary file on a full disk, let the scanner read fewer bytes than the file kept. Such bytes are now refused,
  whatever the policy for files not scanned, with the error result `The file could not be copied whole for the scan.`.
  The new constructor argument `contentsBuffer` names the buffer, `php://temp` by default.
- Refuses `easycorp/easyadmin-bundle` before 5.11.2 when it is installed: the security release of 2026-12-15 fixes the
  advisories on the versions up to 5.11.1, among them custom actions and nested forms that bypass
  `setEntityPermission()` or the `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and
  uploaded files saved under an executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2:
  `GHSA-6f79-wg5c-74vr` and `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`,
  `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`,
  `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`,
  `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c`
  (moderate); `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).
- Requires `phil/upload-scan` 0.1.2-alpha, released beside this version with its security fixes (audits P-9, P-15);
  earlier versions are no longer accepted.
- An original of `phil/media-bundle` is scanned under the name it was sent under, `photo.php.jpg`, now that the media
  library stores it under the extension of its detected type, `photo.bin`: `ScanningMediaStorage` implements the
  library's `NamedMediaStorage`, so the antivirus, `FileInfected` and the record of the quarantine name the file the
  user sent, the one an investigation looks for. The quarantined file itself is still named by random digits
  ([ASVS 5.3.2](doc/asvs.md)).

### Changed

- Accepts `phil/monitoring-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Refuses `phil/media-bundle` before 0.6 when it is installed, the first version with `NamedMediaStorage`, which
  `ScanningMediaStorage` implements; the development requirements ask for 0.6.

## 0.1.4-alpha - 2026-12-11

### Changed

- The development requirements accept `phil/media-bundle` 0.5, the minor version of its main branch, as well as 0.4.

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

## 0.1.3-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/media-bundle` 0.3, the minor version of its main branch and no earlier one,
  so that the package installs on its own beside that bundle.
- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31,
  `easycorp/easyadmin-bundle` 5.10, `symfony/event-dispatcher-contracts` 3.8, `symfony/translation-contracts` 3.8).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.
- `QuarantinePurger` and `FilesystemQuarantine` given no clock read the global clock of `symfony/clock`, `Clock::get()`,
  which `ClockSensitiveTrait::mockTime()` freezes in a test. Requires `symfony/clock` 8.2.

### Fixed

- The list of the quarantine read `?page=` into `PageQuery` with `#[MapQueryString]` and `skip_invalid_attributes`: a
  value that is not a whole number (`?page=abc`, `?page[]=2`) shows the first page instead of answering 400, a page
  below 1 the first, and a page above 100 000 the 100 000th, so that the offset of the query stays bounded.

### Security

- Requires `phil/upload-scan` 0.1.1-alpha, which reads an answer of clamd cut short, or a source stream that stalled, as
  an error and no longer as clean; earlier versions are no longer accepted.
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.1.2-alpha - 2026-11-20

A quarantine that reaches `public/` through a symbolic link is refused like one
written under it.

### Added

- The [ASVS 5.0 mapping](doc/asvs.md), and the order of validation and vote for `#[MapUploadedFile]` in
  [Validation](doc/validation.md#check-access-before-the-scan).

### Security

- The quarantine directory was compared with `public/` as written: a `var/quarantine` linked into `public/`, or a
  `public/` linked to the directory's parent, passed, and the web server would have served the infected files. Both
  paths are compared once their symbolic links are followed too.

## 0.1.1-alpha - 2026-11-18

A quarantined file and its record are readable by their owner alone from the moment
they exist, and an open quarantine directory is narrowed to its owner. See
[Quarantine and events](doc/quarantine-and-events.md).

### Added

- `FilesystemQuarantine`'s argument `tightenOpenDirectory`, and the option `quarantine.tighten_open_directory`, true by
  default: false refuses a directory open to its group or to other users instead of narrowing it.
- The option `admin.enabled`, true by default: false leaves the administration page of the quarantine, its controller
  and its CSRF check out, for an application that installed `symfony/security-csrf` for its own forms.
- `CsrfProtectionPass`: with the administration page registered and `framework.csrf_protection` off, the container
  build stops with a message that names both ways out.
- The documentation page [CSRF](doc/csrf.md): what carries a token, why it is required by default, sending it from a
  form or with `fetch`, and an application that installed the component for another reason.

### Changed

- `phil/media-bundle` 0.2 is accepted beside 0.1.
- The bundle adds the CSRF token `phil_upload_scan_quarantine` to FrameworkBundle's stateless ones: the deletions of
  the administration page are checked by the request's origin, without a session.
- `FilesystemQuarantine::isolate()` narrows an existing directory open to its group or to other users to `0700`
  before it keeps a file, and fails with `QuarantineFailed`, naming the directory and its mode, when it cannot.
- The copy and the record are written as temporary files of the directory created `0600`, then given their names in
  one step, the record last; a failure leaves neither of them, nor a temporary file. A directory reached through a
  symbolic link is used where the link points.

### Security

- The record of a quarantined file, which holds the name it was sent under and the signature found, was created with
  the default mode, and the copy was narrowed to `0600` only after it was created: in a directory open to them,
  other users of the machine could read both. Neither is readable by another user at any moment.

## 0.1.0-alpha - 2026-11-14

### Added

- `PhilUploadScanBundle` and the `phil_upload_scan` configuration: the scanner (`clamd`, `fake`, `null` or a service
  id), the address, timeouts and chunks of clamd, the size limit, `on_error`, the quarantine, its administration
  (`admin.role`, `admin.layout`, `admin.page_size`), its retention (`quarantine.retention_days`), the transport of
  rescans (`rescan.transport`, added to the routing of Messenger) and the integrations; a bad clamd address, or a
  quarantine under `public/`, fails the container build.
- `UploadScanner` and `Inspection`: a path, contents or a stream scanned, decided by the policy, an infected file
  quarantined from the start of its stream, read whole whatever was read of it before, `FileInfected` and
  `FileFlagged` dispatched.
- The `#[CleanFile]` constraint and `CleanFileValidator`, for an `UploadedFile`, a `File` or a path, with the codes
  `INFECTED_ERROR` and `NOT_SCANNED_ERROR` and messages of the application's choice.
- `Quarantine`, its port, and `FilesystemQuarantine`: each infected file kept under a random identifier, read and
  written by its owner only, beside a record of its name, its signature and its date; a quarantine that fails is
  logged and the file still refused.
- `QuarantineInventory` and `QuarantinedFile`, implemented by `FilesystemQuarantine`: the records listed the most
  recent first, read by identifier, deleted with their file. `QuarantineAdminController`, `config/admin_routes.php`
  and its templates: the quarantine a page at a time, a file deleted for good behind a CSRF token and logged, every
  page behind `admin.role`, what a file holds never shown; `QuarantineInventoryPass`, which gives the inventory the
  quarantine when it can be listed and removes the page without one; `QuarantineAdmin::menuItem()`, the link of an
  EasyAdmin menu to the page.
- `QuarantinePurger` and the `phil:upload-scan:purge-quarantine` command: the quarantined files kept longer than the
  retention deleted for good with their records, a page of the inventory at a time, at most `--max` in a run, each
  deletion logged; `--days` for another retention, `--dry-run` to count only.
- `RescanFile`, a message of two identifiers, `RescanTarget`, autoconfigured with the tag
  `phil_upload_scan.rescan_target`, and `RescanFileHandler`, registered when Messenger is installed; `FileRescanned`,
  dispatched once the target resolved the new inspection, for the packages that keep files.
- `ScanningMediaStorage`: the originals of `phil/media-bundle` scanned before they are stored, refused with
  `InvalidMedia`.
- `ScannerHealthCheck`: the antivirus up with its version, or degraded, for `phil/monitoring-bundle`.
- The documentation in `doc/`, one file per topic, indexed by the README, with a clamd service for Docker Compose.
- A functional suite that follows an upload to the quarantine and its page in a booted application, on the fake scanner
  or a real clamd, and the fuzz target `quarantine-record`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
