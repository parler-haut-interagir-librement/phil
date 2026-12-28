# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/bookmarks-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two of them differ by final spaces only. See
[Upgrading from 0.3](doc/installation.md#upgrading-from-03). On PostgreSQL, there is nothing to run.

### Changed

- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/bookmarks.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.
- A wide table scrolls in its own frame, which the keyboard reaches, instead of widening the page.

### Security

- On MySQL and MariaDB, `ann` no longer reads, changes, exports nor erases the bookmarks and the lists of `Ann`, and the
  page `a` is no longer taken for the page `A`: these columns set no collation, so that they folded case and accents.
  `BinaryKeysListener` gives them `utf8mb4_bin`.
- What is of a member is never read nor removed under an identifier that differs by final spaces only, which
  `utf8mb4_bin` ignores: keeping a page for the second of the two throws the `UniqueConstraintViolationException` of
  Doctrine when the first keeps it.

## 0.3.0-alpha - 2026-12-26

### Added

- `BookmarksPrivacy`: with `phil/privacy-bundle` 0.6.4 or later, a member's bookmarks and lists are part of their access
  and erasure requests, which left them out until the application wrote its own exporter and eraser.
- `BookmarkMaintenance::export()` gives when a list was shared (`shared_at`) and when a reminder was sent
  (`reminded_at`).
- `BookmarkFiles::omissions()` says which bookmarks the exported file leaves out for want of an address, and which it
  holds without their reminder; `@PhilBookmarks/export.html.twig` shows them before the download. The export left them
  out without a word. See [Bookmark files](doc/bookmark-files.md#exporting).
- `Bookmarks::add()` takes `note` and `listId`, written with the bookmark.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.4.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- An import a subscriber of `BookmarkAdded` stops no longer loses the note and the list of the bookmark it stopped at:
  the import run again left it without them, as already kept. See [Bookmark files](doc/bookmark-files.md#importing).

## 0.2.1-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-11

### Added

- `BookmarkFiles`: the preview, the import and the export of the Netscape bookmark files of browsers. A note keeps its
  lines and its link, even right before the next one; a folder becomes a list, found whatever its case or created, the
  nested ones named by their path; two links of the same title stay two bookmarks, in their order; the date of a link
  is kept when it is past. Every bookmark imported is private whatever the file says, and the preview says when the
  file marked a link public. Nothing is written when the member's limits would be passed. The reader of the files is
  fuzzed.
- `TargetLinksInterface`, named by the option `links`, between the addresses of a file and the targets; `LinkTargets`
  by default, a web address being its own target of the type `link`.
- `Bookmarks::add()` takes the date a target was kept elsewhere, for an import; `Bookmarks::limit()` and `allows()`,
  `BookmarkLists::limit()`.
- The Twig templates `@PhilBookmarks/bookmarks.html.twig`, `shared_list.html.twig`, `import.html.twig` and
  `toggle.html.twig`, with their own layout and their English and French messages in the `phil_bookmarks` domain: the
  notes show on their lines, a shared list is left out of search engines and sends no referrer, the button carries
  `aria-pressed` and works without JavaScript.

### Changed

- A note takes a classic Mac OS line break, `\r`, as a line break, kept as `\n`, instead of refusing it.

## 0.1.0-alpha - 2026-12-08

### Added

- Private bookmarks on any target the application names by a type and an identifier, one per member and target; a
  target already kept answers its bookmark; `toggle()` for a button; `among()` for the targets of a page, 200 at most.
- The label of a bookmark, the title its target had, and `BookmarkMaintenance::targetRemoved()` and
  `targetRelabelled()`: a bookmark whose target was removed stays, and says so, with the first date kept.
- A member's note on a bookmark, 1,000 characters, line breaks allowed.
- Named lists, unique among the member's lists whatever their case; a bookmark sits in one list at most, and deleting
  a list keeps its bookmarks out of any list.
- Lists shared by a secret link of 256 random bits in base64url, of which only the SHA-256 is kept: the name and the
  bookmarks, never the member nor the notes, without the targets removed and those the policy hides from the reader.
- Dated reminders, in the future and ten years ahead at most, sent by `Reminders::sendDue()` and the command
  `phil:bookmarks:remind` in batches saved as sent in one transaction.
- `TargetPolicyInterface` and `OpenTargetPolicy`; `target_types` to bound the types bookmarked.
- Bounds: 5,000 bookmarks and 100 lists per member by default, listings of 1 to 200 rows.
- The export of a member's lists and bookmarks for an access request, and their erasure.
- PSR-14 events with identifiers only: `BookmarkAdded`, `BookmarkRemoved`, `BookmarkReminderDue`.
- `DoctrineBookmarkRepository`, mapped by attributes, whose transactions are undone by the connection so that a
  refusal leaves the entity manager open, and `InMemoryBookmarkRepository`, under one contract of tests.
- The configuration `phil_bookmarks`, the documentation in `doc/` and a benchmark.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
- Instants kept in UTC: every date column is mapped as `datetime_utc_immutable` and the queries that compare instants
  pass the same type, whatever the time zone of the PHP process.
