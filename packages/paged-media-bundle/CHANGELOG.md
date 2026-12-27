# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/paged-media-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Changed

- The notes of a printed document are numbered by chapter, a `header` of level 1, instead of through the whole document;
  one list at the end of the document, `Placement::EndOfDocument`, keeps one numbering. Redefine the `NoteResolver`
  service with `Restart::Document` for the numbering of before.
- That service is the one autowiring gives to the whole application: a page on the screen that lists its notes at the end
  of the document calls `$resolver->withRestart(Restart::Document)`, or two of its notes bear the same number.
- Refuses `phil/footnotes-sidenotes` before 0.1.3-alpha when installed, which has no `withRestart()`; the development
  requirements take the same version.

## 0.3.1-alpha - 2026-12-26

### Changed

- The documentation asks for Gotenberg 9.13.0 at least: before it, a crafted document could make the server call
  addresses of its choice. Update your server.
- The development requirements take `phil/ujo` 0.3, the minor version published on 2026-12-18, and no earlier one.
- The development requirements accept `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.3.0-alpha - 2026-12-18

### Added

- `storage.served_by_web_server`, false by default, and the second argument of `DirectoryStorage`,
  `$servedByWebServer`: they accept a storage directory open to other users, for a web server that serves the files
  from it.

### Security

- `DirectoryStorage` refuses a storage directory that already exists and is open to its group or to other users,
  instead of keeping each file in it: the rendered PDFs under it were as reachable as its mode let them. The directory
  is never narrowed, as it may be shared on purpose: narrow it to its owner (`chmod 0700`), or set
  `storage.served_by_web_server: true`. The storage directory it creates is open to its owner only (mode 0700), its
  missing parents too. A directory under the storage keeps its mode. See
  [The storage and the event](doc/messenger.md#the-storage-and-the-event).

## 0.2.0-alpha - 2026-12-16

`DirectoryStorage` creates its directories and files readable by their owner only.

### Changed

- The development requirements take `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- `DirectoryStorage` creates the directories it needs with mode 0700 instead of 0775, and each file readable by its
  owner only (mode 0600) under a temporary name of its directory, renamed to its path once written. Before, the
  rendered PDFs and their directories took the mode of the umask, often readable by every local account, and a reader
  could see a file half written. A directory that already exists keeps its mode; a file that cannot be written leaves
  nothing behind. Give the storage to the account that runs the workers, and serve the files through the application.
  See [The storage and the event](doc/messenger.md#the-storage-and-the-event).
- Requires `phil/paged-media` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-01

### Changed

- The development requirements ask for the latest minor of each dependency (`symfony/http-client-contracts` 3.8).

### Security

- Requires `phil/paged-media` 0.1.2-alpha, which puts a timeout on its calls to the vault, and no longer accepts the
  vulnerable versions of its own dependencies; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-18

A kept job is readable by its owner alone from the moment it exists, and an open
jobs directory is narrowed to its owner. See [The job store](doc/messenger.md#the-job-store).

### Added

- `jobs.tighten_open_directory`, true by default, and the matching argument of `DirectoryJobStore`: false refuses a
  jobs directory open to its group or to other users instead of narrowing it.

### Changed

- `DirectoryJobStore` narrows an existing directory open to its group or to other users to `0700` before a job is
  kept in it, and refuses it, with a `StorageFailed` naming the directory and its mode, when it cannot be narrowed.
- `DirectoryJobStore::keep()` writes the job as a temporary file of the directory, created `0600`, then renames it to
  its identifier's name; a failure removes the temporary file.

### Security

- A job was written at its final path with the default mode, then narrowed to `0600`: another user of the machine
  could read its documents and parameters while it was written, from a directory open to them. No byte of a job is
  readable by another user at any moment.

## 0.1.0-alpha - 2026-11-13

### Added

- `PagedMedia`, the native writer and Gotenberg behind one service: `render()` and `renderTemplate()`, sent on to
  Gotenberg when stages are given; `process()` and `convert()`; `signature()` and `timestamp()` from the
  configuration's ports; `finish()`, which ends a list with them; `gotenberg()`; `printHtml()`, HTML and CSS through
  the `PrintEngine` of the application, for which `phil/paged-media-weasyprint` is suggested; `alreadyAnnounced()`,
  the same service announcing nothing, for the worker that makes a queued print.
- `PrintSubject` and the `PrintStarting` event, dispatched before a print that names its work starts or is queued;
  `UnnamedPrintStarting`, dispatched instead before a print that names no work.
- `PrintableHtml`, a page for the engine; `PrintedNotes` and `NotesPage`, a UJO (Universal JSON Output) document with its
  notes resolved and placed by `phil/footnotes-sidenotes`.
- `DocumentTemplate`, `#[AsDocumentTemplate]` and `DocumentTemplates`: documents of the native writer drawn from
  parameters, registered by name.
- `PdfStorage`, `DirectoryStorage`, which refuses a path that leaves its directory, and the `PdfStored` event, which
  gives the job's identifier.
- `JobStore`, the claim check of the messages, `DirectoryJobStore`, one JSON file per job under a random identifier,
  readable by its owner only, and `JobCodec`, which writes a job as JSON and refuses one it did not write;
  `RenderJob`, `PipelineJob`, `ConversionJob` and `StoredStage`.
- `PhilPagedMediaBundle` and the `phil_paged_media` configuration: `gotenberg` (URL, basic authentication, timeout,
  HTTP client service), `signing` (the certificate source `file`, `inline` or `vault`, checked for what each needs, the
  timestamp authority, and the reason, location, contact, name and PAdES of every signature), `storage` and `jobs`
  (its directory, `remove_failed`, `cache_pool` and `lifetime`), and `templates` (`enabled`, `font`, `bold_font`).
- `PagedMediaQueue`, which keeps a job and dispatches the Messenger message `RenderPdf`, `RunPipeline` or
  `ConvertDocuments`, carrying the job's identifier only; signed and timestamped by the configuration when asked; and
  `PagedMediaHandler`, which keeps their files, forgets their jobs and retries a failure that may pass; and
  `FailedJobPurger`, which forgets the job of a message that failed for good, in a worker or on the `sync://`
  transport, unless `jobs.remove_failed` is false.
- The printed templates of `phil/paged-media` registered as document templates, unless `templates.enabled` is false:
  `paged_media.name_badges`, `address_labels`, `product_labels`, `shelf_labels`, `gift_cards`, `download_cards`,
  `calendar` and `large_print`, drawn from JSON-like parameters read by path, in the TrueType fonts of
  `templates.font` and `templates.bold_font` or in Helvetica.
- `CacheJobStore`, chosen by `jobs.cache_pool`: the jobs in a PSR-6 cache pool shared by every worker, kept for
  `jobs.lifetime` seconds or the pool's default; the transport's `claim_check` of Messenger 8.2 documented as a guard.
- `NotConfigured`, `UnknownTemplate`, `InvalidTemplateParameters`, `StorageFailed` (with the exception that caused it)
  and `JobUnavailable`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
