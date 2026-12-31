# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/release-notes` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- Accepts `phil/migration` 0.2 as well as 0.1.

## 0.1.0-alpha - 2026-12-26

### Added

- Composer refuses the versions with a known vulnerability through `config.policy`, in place of
  `roave/security-advisories`, which no longer installs on a PHP release behind its security floor.
- `Feed\ReleaseNotesFeed`, with `phil/feed-bundle`, suggested: the notes of one locale for members as an Atom, RSS
  and JSON feed, the newest first and paged; each entry a note of its category, at the fragment `#note-<id>` of the
  page of the channel.
- `RecordingPublisher`, the publisher of `phil/migration`'s announcer that keeps, for each recorded transport and its
  locale, the items of a list of each message as notes, titles and blank lines left out, and passes the messages of
  the other transports to the publisher it wraps; an item that is no note fails the message once the others are kept.
- `NoteLine`: an item of a Markdown list, maybe headed by its category, `[new]`, `[improved]` or `[fixed]`, and its
  audience, `[admins]` or `[members]`, each once in either order; a text of 1 to 1 000 characters on one line, without
  a control character nor one that turns the direction of the text; `parse()` reads it strictly, `toLine()` writes it back.
- `ReleaseNote`: a note kept, its locale and its moment in UTC, with an identifier from its locale, category,
  audience, text and day, so that the same note announced twice the same day is kept once.
- `WhatsNew`, the panel's service: `latest()` gives the notes of a locale for a reader, newest first, 20 by default
  and 100 at most; `unread()` counts those announced since the member last read; `markAllRead()`.
- `Audience`: an administrator reads the notes of members too.
- `Changelog::section()`: a section in the manner of Keep a Changelog, grouped by category, its headings and level
  chosen by the application.
- `Contract\ReleaseNotesStore` and `Contract\ReadMarkers`, with their in-memory implementations.
- The fuzz target `release-note-line` and the benchmark `ReleaseNotesBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
