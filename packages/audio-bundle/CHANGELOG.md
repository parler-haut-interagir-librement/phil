# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/audio-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Fixed

- A job is tried again when the media storage fails: it was given up as if the recording were missing. The development
  requirements take `phil/media-bundle` 0.9, whose storages tell a failure from a missing file.

## 0.3.1-alpha - 2026-12-26

### Changed

- Requires `phil/audio` 0.2.2-alpha; earlier versions are no longer accepted.

### Security

- Refuses `phil/media-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.
- Requires `phil/timed-text` 0.1.4-alpha, its latest security release, at least; earlier versions are no longer
  accepted.

## 0.3.0-alpha - 2026-12-22

### Changed

- The development requirements take `phil/media-bundle` 0.7, the minor version published on 2026-12-18, and no earlier
  one.

### Removed

- The Shadcn kit is no longer offered for the player's Button: `phil/ux-kit-shadcn` is abandoned, and the player draws
  with `phil/ux-kit-bundle` only.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Added

- `MediaRenditions`, tagged `phil_media.derived_files` when phil/media-bundle 0.7 or later is installed: deleting a
  medium deletes its renditions and its waveform through the `RenditionStore`, the store of the application included.

### Security

- The renditions and the waveform of an audio file no longer outlive it: phil/media-bundle 0.7 deletes them with the
  medium, and a job that kept one while the file was being deleted deletes everything kept for it once it sees the file
  gone. Before, they stayed in the storage under `audio/<medium>/`, private recordings included.
- `MediaLibraryAudioFiles::localCopy()` creates the local copy of a medium in a directory of its own, made for the copy
  in `temporary_directory` and open to its owner only (mode 0700), deleted with the copy on release or when the copy
  fails. Before, the copy was a file of `temporary_directory` itself, born with the mode of the umask an instant before
  its `chmod()` to 0600: another local account could open it then and read the private recording as it was written.
  The path of a copy is now `phil-audio-source-<random>/source`, and `release()` deletes only a path of that exact
  shape.

### Changed

- `RenditionStore` has `delete(string $mediaId)`, which deletes every rendition, excerpt and waveform kept for a file,
  and `AudioFiles` has `exists(string $mediaId)`, which says whether the file is still there: a store or a source of
  files of the application's own implements them.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- The development requirements accept `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.5-alpha - 2026-12-16

### Security

- `TranscodeAudioHandler` writes each rendition in a directory of its own, made for the job in `temporary_directory`
  and open to its owner only (mode 0700), deleted with the rendition whatever happens. Before, the rendition was a file
  of `temporary_directory` itself, created by ffmpeg with the mode of the umask, and another local account could read a
  private recording while it was transcoded. This holds whatever the version of `phil/audio`; with `phil/audio`
  0.2.0-alpha, the file is also readable by its owner only, as are the samples of a waveform. A directory that cannot be
  made fails as any error, under the retry strategy of the transport.
- Requires `phil/audio` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.

### Changed

- The development requirements accept `phil/media-bundle` 0.6, the minor version its main branch opens, as well as
  0.4 and 0.5.
- The development requirements take `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

## 0.1.4-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Changed

- The development requirements take `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer
  accepted.
- The development requirements accept `phil/media-bundle` 0.5, the minor version of its main branch, as well as 0.4.

## 0.1.3-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/media-bundle` 0.3, the minor version of its main branch and no earlier one,
  so that the package installs on its own beside that bundle.

### Security

- Requires `phil/audio` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own dependencies; earlier
  versions are no longer accepted.
- Requires `phil/timed-text` 0.1.2-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-25

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Fixed

- The compiler pass that removes Messenger handlers runs before the one of
  `symfony/messenger`, which Symfony 8.2 registers in its own bundle at the default priority: the container no
  longer fails to build with a handler locator that names a removed service.

## 0.1.1-alpha - 2026-11-18

### Changed

- `phil/media-bundle` 0.2 is accepted beside 0.1.1.

## 0.1.0-alpha - 2026-11-15

### Added

- The configuration `phil_audio`: the tools, `null` or `ffmpeg`, the programs and limits of ffmpeg, the renditions by
  name — refused when no encoder takes them —, the waveform, the default listening policy, the storage and the
  subdirectory of the recipes of the kit.
- The jobs: `AudioJobs::schedule()` and the messages `TranscodeAudio` and `ComputeWaveform`, identifiers and instants
  only; their handlers, which delete their temporary files whatever happens and fail for good on a file gone, a
  rendition unknown or a file refused; no job without a tool or without a message bus.
- The ports `AudioFiles` and `RenditionStore`, and their adapters on phil/media-bundle: local copies with random names,
  created for the copy alone, readable by their owner only, streamed from the storage by `MediaLibrary::readOriginal()`
  of phil/media-bundle 0.1.1 or later (a conflict with older versions), deleted when the copy fails, an original missing
  a file gone and a failing storage or disk an error the job may retry; results under `<prefix>/<medium>/`, keys that
  never leave their folder.
- The player `PhilAudio:Player`: the browser's audio element, the files the listener may hear, a sentence before a
  purchase, the chapters and the transcripts as links to their instants, drawn with the recipe Button of the kit.
- The Stimulus controller `player` and its stylesheet: the waveform in SVG, seeking from a chapter, a cue or the
  waveform, the current chapter and cue marked.
- The texts of the player in English, French, Spanish, German, Italian and Portuguese.
- The Flex recipe `recipe/0.1`: the bundle and its configuration.
- The package skeleton, its documentation in `doc/`, `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
