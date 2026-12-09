# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the notes elsewhere | Implement `Contract\AdminNotesStoreInterface` and pass it to `AdminNotes`. |
| Decide who reads, writes and manages staff notes | Implement `Contract\NoteAccessPolicyInterface` and pass it to `AdminNotes`. |
| Journal every change | Listen to `Event\NoteAdded`, `Event\NoteEdited`, `Event\NoteDeleted`, `Event\NotePinned` and `Event\NoteUnpinned`. |
| Journal who consulted the notes on a record | Listen to `Event\NotesViewed`. |
| Tell colleagues a note mentions them | Listen to `Event\NoteAdded`, read the note, and pass its body to a mentions service. |
| Record a retention run | Listen to `Event\NotesExpired`. |
| Read a note from a form, an API request or an import | Pass the array to `NoteDraft::fromArray()`. |
| Freeze time | Pass a PSR-20 clock. |

## Implementing the store

- Keep the notes in one table keyed by identifier, with the record's type and identifier, the scope, the author, the
  body, and the moments written, changed and pinned. Index it by record, scope and author, for `notesOn()` and
  `countOn()`, by author, for `notesBy()` and `forgetAuthor()`, and by the moment changed, for
  `deleteChangedBefore()`.
- `notesOn()` gives every staff note of the record when the author is null, or that author's personal notes; it needs
  no order, the library sorts. `countOn()` gives the same count, and how many of those notes are pinned.
- `save()` replaces a note with the same identifier. `deleteChangedBefore()` keeps the pinned notes when asked.
- `forgetAuthor()` deletes the member's personal notes and sets the author of their staff notes to null, in one
  transaction.
- The library checks every identifier, bound and right before it calls the store: the store keeps what it is given.
