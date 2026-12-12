# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/admin-notes` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-11

### Added

- `AdminNotes`, the service: `add()`, `edit()`, `delete()`, `pin()`, `unpin()`, `get()`, `notesOn()`, `count()`,
  `expire()`, `exportOf()`, `forgetMember()` and `forgetRecord()`; five hundred notes per record and scope, three
  pinned, pages of 1 to 100 notes.
- `NoteDraft`: a body of 1 to 5 000 characters of plain text, trimmed, line endings made `\n`, without a control
  character but a line break, and a scope; `fromArray()` reads it strictly, `toArray()` gives it back.
- `Scope`: staff, read by whom the access policy lets, or personal, read by its author alone.
- `Note`, a note kept: its identifier, a ULID, its record, scope, author, body, and when it was written, changed and
  pinned; `isPinned()`, `isEdited()`, `withBody()`, `withPinnedAt()`, `withoutAuthor()`, `toArray()`.
- `RecordRef`, a record of the application by type and identifier, never copied; `key()`, `equals()`.
- `Contract\NoteAccessPolicyInterface`, asked whether a member reads, writes or manages the staff notes of a record,
  and `StaffListPolicy`, a list of staff and managers.
- A note the member may not read reads the same as no note: `Exception\NoteNotFound` either way.
- Pinned notes first, last pinned first, then the others newest first; the next page starts after a note.
- `Contract\AdminNotesStoreInterface` and `InMemoryAdminNotesStore`.
- `Identifier`, the checks of members and note identifiers.
- The events `NoteAdded`, `NoteEdited`, `NoteDeleted`, `NotePinned`, `NoteUnpinned` and `NotesViewed`, with
  identifiers only, and `NotesExpired`, with a count.
- The retention, `expire()`, which may keep pinned notes; the export of a member's data, without the names of the
  staff; forgetting a member or a record.
- The exceptions `InvalidNote`, `NoteNotFound`, `NoteAccessDenied` and `NoteLimitReached`, under
  `Exception\AdminNotesExceptionInterface`.
- The fuzz target `admin-note-draft` and the benchmark `AdminNotesBench`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
