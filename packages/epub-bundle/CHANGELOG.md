# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/epub-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.7-alpha.

### Changed

- The development requirements accept `phil/media-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.1.6-alpha - 2026-12-29

### Security

- [FrankenPHP's worker mode](doc/messenger.md#frankenphps-worker-mode) asks for FrankenPHP 1.14.3 or later in worker
  mode: its notes list six flaws, three medium and three low, one of them in worker mode, on file systems that ignore
  case. The page names the two that the installation avoids, which have no fix in the code.

## 0.1.5-alpha - 2026-12-26

### Security

- Refuses `phil/media-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.1.4-alpha - 2026-12-22

### Changed

- The development requirements take `phil/media-bundle` 0.7, the minor version published on 2026-12-18, and no earlier
  one.

### Security

- [FrankenPHP's worker mode](doc/messenger.md#frankenphps-worker-mode) asks for FrankenPHP 1.14.2 or later in worker
  mode: that release fixes thirteen flaws, one of them high, for a `root` built from a value of the client, and three in
  worker mode.

## 0.1.3-alpha - 2026-12-15

### Security

- `MediaAssets` names an image or a font of the media library after the type found in its bytes,
  `images/<id>-photo.png` for a PNG image sent as `photo.php.jpg`, never after the extension of the name it was sent
  under, and its name is the medium's safe name up to its first dot. A path given is still checked by `phil/epub`,
  which refuses one that is absolute or leaves the book through `..` (zip slip).
- `DirectoryStorage` refuses a path on a Windows drive, `C:/books/book.epub` or `C:\book.epub`, as it refuses another
  absolute path.

### Changed

- The development requirements accept `phil/media-bundle` 0.5, the minor version of its main branch, as well as 0.4.
- The development requirements accept `phil/media-bundle` 0.6, the minor version its main branch opens, as well as
  0.4 and 0.5.

## 0.1.2-alpha - 2026-12-08

Documentation and development only.

### Changed

- [Messenger](doc/messenger.md) recommends `messenger:consume --concurrency` for books, which are slow handlers, now
  that Symfony 8.2.0 no longer has the parent flush a child inside a handler (symfony/symfony#68459); it explains the
  first message of each group after every restart, the connections multiplied by the size of the pool, separate
  transports and workers for slow and urgent messages, `--time-limit`, and `--memory-limit`, which also stops the parent
  past the limit.

- The development requirements accept `phil/media-bundle` 0.3, the minor version of its main branch and no earlier one,
  so that the package installs on its own beside that bundle.

### Security

- [FrankenPHP's worker mode](doc/messenger.md#frankenphps-worker-mode) asks for FrankenPHP 1.14.1 or later in worker
  mode, a `worker` declared by its `file` without a `match` rule, a fixed `root` for `php_server`, and `random_int()` or
  `Random\Randomizer` rather than `mt_rand()`, `rand()` or `shuffle()`, which a worker never seeds again.

## 0.1.1-alpha - 2026-11-18

### Changed

- `phil/media-bundle` 0.2 is accepted beside 0.1.

## 0.1.0-alpha - 2026-11-13

### Added

- `Epubs`: a book written to bytes or kept in the storage, and the book a source builds from an identifier.
- `BookSource`, `#[AsBookSource]` and `BookSources`: the application's books built from an identifier, registered by
  name, and `UnknownBookSource`.
- The `EpubStorage` port, `DirectoryStorage`, which refuses a path that leaves its directory, `MediaLibraryStorage`,
  which keeps each book as a medium of `phil/media-bundle`, in a collection when configured, and `StorageFailed`.
- `PhilEpubBundle` and the `phil_epub` configuration: `temporary_directory`, `storage` (`directory` or `media`, the
  directory, the media collection) and `fonts` (obfuscation, folder, stylesheet).
- The Messenger message `WriteEpub`, carrying a source name, an identifier and a path, `EpubHandler`, which retries a
  failure that may pass, and the `EpubStored` event.
- The command `phil:epub:write`, to the storage or to a file (`--output`).
- `EpubFonts`, the families of the font directory of `phil/fonts-bundle` embedded in a book — the smallest file of each
  face, obfuscated when configured, a stylesheet of their rules —, refusing a face whose licence forbids embedding or
  allows bitmaps only with `FontNotEmbeddable`; `MediaAssets`, the media of `phil/media-bundle` as images, a cover with
  its alternative text, or fonts; `RequiredServicesPass`, which removes them when their bundle is not enabled.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
