# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/publishing` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-12

### Added

- `PagePublished` and `PageRetired`: a page that goes online or offline, with its canonical address (a
  `Phil\Url\Url`), its language as a BCP 47 tag, an « indexable » flag and the identifier its owning package gives
  it; immutable, checked on construction.
- `Contract\PageEvent`, the four read-only fields both events carry.
- `Exception\InvalidPageEvent`: a language that is not a BCP 47 tag of 35 characters at most, or an owner identifier
  that is empty, longer than 255 bytes, or holds a control character or surrounding spaces.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
