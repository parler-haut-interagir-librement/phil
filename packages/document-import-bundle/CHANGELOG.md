# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/document-import-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.4-alpha.

### Changed

- The development requirements accept `phil/media-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.2.3-alpha - 2026-12-29

### Security

- [FrankenPHP's worker mode](doc/worker.md#frankenphps-worker-mode) asks for FrankenPHP 1.14.3 or later in worker mode:
  its notes list six flaws, three medium and three low, one of them in worker mode, on file systems that ignore case.
  The page names the two that the installation avoids, which have no fix in the code.

## 0.2.2-alpha - 2026-12-26

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.
- Requires `phil/document-import` 0.2.1-alpha; earlier versions are no longer accepted.

### Security

- Refuses `phil/media-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.
- Refuses `phil/upload-scan-bundle` before 0.2.4-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.2.1-alpha - 2026-12-22

### Changed

- Requires `phil/document-import` 0.2, `phil/svg-sanitizer` 0.2 and `phil/ujo` 0.3, the minor versions published on
  2026-12-18, and no earlier ones.
- The development requirements take `phil/media-bundle` 0.7, the minor version published on 2026-12-18, and no earlier
  one.

### Security

- [FrankenPHP's worker mode](doc/worker.md#frankenphps-worker-mode) asks for FrankenPHP 1.14.2 or later in worker mode:
  that release fixes thirteen flaws, one of them high, for a `root` built from a value of the client, and three in
  worker mode.
- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-16

`FilesystemPendingImports` refuses a directory open to other accounts.

### Changed

- The development requirements accept `phil/media-bundle` 0.5, the minor version of its main branch, as well as 0.4.
- The development requirements accept `phil/media-bundle` 0.6, the minor version its main branch opens, as well as
  0.4 and 0.5.
- Requires `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/upload-scan-bundle` 0.2, the minor version published on 2026-12-15, and no
  earlier one.

### Security

- `FilesystemPendingImports` refuses a directory that grants any permission to its group or to other accounts, and
  creates each file with mode 0600 under a temporary name before renaming it into place. A directory made beforehand
  with a wider mode let another local account read the files waiting for the worker, and a file was created with the
  mode of the umask, then narrowed: an account that opened it in between kept reading what was written next. Give
  `async.directory` mode 0700. See [Where the files wait](doc/worker.md#where-the-files-wait).
- A file whose name is not UTF-8 no longer leaves its bytes in the directory of the pending imports: its name and
  format are encoded before any write, and a write that fails removes what was written.
- Requires `phil/document-import` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-08

Documentation and development only.

### Changed

- [Imports on a worker](doc/worker.md) recommends `messenger:consume --concurrency` for imports, which are slow
  handlers, now that Symfony 8.2.0 no longer has the parent flush a child inside a handler (symfony/symfony#68459); it
  explains the first message of each group after every restart, the connections multiplied by the size of the pool,
  separate transports and workers for slow and urgent messages, `--time-limit`, and `--memory-limit`, which also stops
  the parent past the limit.

- The development requirements accept `phil/media-bundle` 0.3, the minor version of its main branch and no earlier one,
  so that the package installs on its own beside that bundle.
- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31,
  `symfony/event-dispatcher-contracts` 3.8).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Security

- [FrankenPHP's worker mode](doc/worker.md#frankenphps-worker-mode) asks for FrankenPHP 1.14.1 or later in worker mode,
  a `worker` declared by its `file` without a `match` rule, a fixed `root` for `php_server`, and `random_int()` or
  `Random\Randomizer` rather than `mt_rand()`, `rand()` or `shuffle()`, which a worker never seeds again.
- Requires `phil/document-import` 0.1.2-alpha, which no longer accepts the versions of `phil/markup` before its security
  fix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-20

### Added

- The `DocumentImporter`, `DocumentExporter` and `SvgSanitizer` services, the importer with the configured limits,
  style map and media store, the exporter with the configured media source and temporary directory, the sanitizer
  with the configured policy.
- `PhilDocumentImportBundle` and the `phil_document_import` configuration: `media` — the store, `auto`, `library` or
  `folder`, the prefix of the folder store, the collection of the media library —, `formats` read and written,
  `limits` — sizes once decoded, depth, objects of a PDF —, `styles`, the block each paragraph style becomes, the
  title of the `report`, `scan` — `auto`, `on` or `off` —, `async` — the transport, the directory or the store of the
  files waiting for the worker —, the `export` media source and temporary directory, and `svg` — the limits of size,
  depth and elements, raster images in `data:` addresses, animation and the schemes of links —, each value checked;
  `phil/media-bundle` and `phil/upload-scan-bundle` found by their names in the kernel's list of bundles.
- `DocumentImports`: imports only the accepted formats, refusing any other before a reader opens it, refuses an
  upload larger than the limits before reading it and any document larger than them, Markdown and HTML included,
  reads the format of an upload from its client name, hands each file to the `DocumentScreening` before it is parsed,
  dispatches `DocumentImported` with the result, its report and the claim of an import on a worker, adds the report
  to the document under the configured title, accepts a file by its size and format alone with `accept()`, gives the
  report title, and exports only the accepted formats.
- `UploadScanScreening`: each file inspected by the scanner of `phil/upload-scan-bundle` under the context
  `document_import` before it is parsed, an infected file or one that could not be checked refused with
  `InvalidDocument`, registered when that bundle is.
- `DocumentImportQueue`, `ImportDocumentHandler` and the `ImportDocument` message: a file accepted at once by its size
  and format, kept in `PendingImports`, imported on a Messenger worker from a message that carries its claim alone,
  `DocumentImported` or `DocumentImportFailed` dispatched with the claim, the claim released once the library
  answered and kept for the next try on any other error; `ImportDocument` routed to the configured transport.
- `FilesystemPendingImports`: the files waiting for the worker in a directory readable by their owner only, under
  claims of 32 random hexadecimal digits that never reach outside it.
- `@PhilDocumentImport/report.html.twig`: the report of an import as an HTML fragment, under the configured title
  through the Twig function `document_import_report_title()`, or a title, heading level and identifier given.
- `MediaLibraryStore`: the images of an imported document uploaded to the media library of `phil/media-bundle`, in
  the configured collection, created the first time, with their text alternative, and shown at the address of the
  `phil_document_import.media_address` closure, the URL of `media_url()` by default.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_document_import.yaml`, the media store
  and the scan left to `auto`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
