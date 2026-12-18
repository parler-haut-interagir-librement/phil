# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/announcement-bar` will be documented in this file.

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

## 0.1.0-alpha - 2026-11-29

### Added

- `Announcement`: one message of the bar — an identifier, a line of plain text without control or bidirectional
  override characters, a level, a link, a period from its start to its end excluded, an audience and whether it may be
  closed —, with the fingerprint of what the visitor reads and its dismissal key.
- `AnnouncementLink`: a path of the site or an `http` or `https` address read by `phil/url`, and its label.
- `Level`: info, warning or urgent, their order and the ARIA role of the bar, `alert` for an urgent announcement only.
- `Audience` and `Visitors`: signed-in visitors or guests, roles, paths included and excluded at segment boundaries,
  and language tags with their variants.
- `Visitor`: the path, sign-in, roles, language and dismissals of the visitor of one page.
- `Board`: the announcements in the editors' order, placed before or after one another; the announcement shown to a
  visitor, the most pressing level first, every announcement shown, and the next instant the bar may change.
- `Dismissals`: the announcements a visitor closed, by version, at most 50, stored as a short text read back within a
  size limit without ever failing.
- The exceptions `InvalidAnnouncement` and `InvalidPlacement`, under `AnnouncementBarExceptionInterface`.
- The fuzz target of the stored dismissals, and the benchmark of a page on a board of 500 announcements.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
