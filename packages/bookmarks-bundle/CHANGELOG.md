# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/bookmarks-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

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
