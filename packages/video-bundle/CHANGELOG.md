# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/video-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- Requires `phil/timed-text` 0.1.4-alpha, its latest security release, at least; earlier versions are no longer
  accepted.

## 0.2.0-alpha - 2026-12-22

### Removed

- The Shadcn kit is no longer offered for the player's recipes: `phil/ux-kit-shadcn` is abandoned, and the player
  draws with `phil/ux-kit-bundle` only.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.7-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.

## 0.1.6-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.4-alpha - 2026-12-08

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- `ProgressController`, whose origin check is no sign-in, reads the viewing with `RequestBody::read()` of
  phil/safe-http: a `Content-Length` that declares more than `MAX_BYTES` is answered `413` before a byte is read, where
  the body was read to one byte past the kilobyte first; a body without a length, or longer than its length says, is
  still read to one byte past it and no further. Requires `phil/safe-http` 0.3.0-alpha.

## 0.1.3-alpha - 2026-12-01

### Security

- Requires `phil/timed-text` 0.1.2-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-29

### Security

- `ProgressController`, whose origin check is no sign-in, compared the body with its kilobyte after reading it whole.
  It reads the stream to one byte past `MAX_BYTES` and no further.

### Changed

- The development requirements take `twig/twig` and `twig/html-extra` 3.31.1 or later, which fixes the advisories of its
  sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- Requires the latest minor of each dependency (`symfony/service-contracts` 3.8), and of each development requirement
  (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8, `twig/extra-bundle` 3.31, `twig/html-extra` 3.31).

## 0.1.0-alpha - 2026-11-15

### Added

- The videos: `HostedVideo` with its `VideoSource`s, an HLS stream and its `TextTrack`s; `LinkedVideo` of YouTube or
  Vimeo, read from the address an author pastes, its player without cookies from phil/url; a poster, a transcript and
  chapters from phil/timed-text for both.
- The player `PhilVideo:Player`: a hosted video drawn with the recipe Video of the kit, no autoplay, nothing fetched
  before the viewer asks; a linked video behind a facade of the site's image, a button and a link to the platform;
  chapters and transcript beside, links to their instants for a hosted video.
- The Stimulus controller `player` and its stylesheet: the platform's player loaded only when pressed, in a sandboxed
  frame; the HLS stream where the browser plays it; seeking; the current chapter and cue marked; the parts watched sent
  only when the page says the viewer agreed.
- Viewing progress with consent: `ViewingProgress`, `Heatmap`, `ViewingTracker`, the ports `ViewingConsent` and
  `ViewingStore`, the event `VideoProgressed`, `NoViewingConsent`, `InMemoryViewingStore` and `CacheViewingStore`.
- `ProgressController` and its route: a kilobyte from a page of the site, `204` whether counted or not, never cached.
- `TextTrackResponse`: a `Track` served as WebVTT.
- The configuration `phil_video`: tracking, its endpoint, consent and store, and the subdirectory of the recipes of the
  kit.
- The texts of the player in English, French, Spanish, German, Italian and Portuguese.
- The fuzz targets `linked-url` and `progress`.
- The package skeleton, its documentation in `doc/`, `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
