# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `AdminNotes` | The service: `add()`, `edit()`, `delete()`, `pin()`, `unpin()`, `get()`, `notesOn()`, `count()`, `expire()`, `exportOf()`, `forgetMember()`, `forgetRecord()`. |
| `NoteDraft` | What a member asks to write: a body and a scope; `fromArray()`, `toArray()`, `body()`. |
| `Note` | A note kept: identifier, record, scope, author, body, moments written, changed and pinned; `isPinned()`, `isEdited()`, `withBody()`, `withPinnedAt()`, `withoutAuthor()`, `toArray()`. |
| `Scope` | Staff or personal. |
| `RecordRef` | A record of the application by type and identifier; `key()`, `equals()`. |
| `Identifier` | The checks of members and note identifiers. |
| `Contract\NoteAccessPolicyInterface`, `StaffListPolicy` | Who reads, writes and manages the staff notes of a record; a list of staff and managers. |
| `Contract\AdminNotesStoreInterface`, `InMemoryAdminNotesStore` | Where the notes are kept. |
| `Event\NoteAdded`, `Event\NoteEdited`, `Event\NoteDeleted` | Dispatched after a note is written, changed or deleted, with identifiers only. |
| `Event\NotePinned`, `Event\NoteUnpinned` | Dispatched after a note is pinned or unpinned, with identifiers only. |
| `Event\NotesViewed` | Dispatched after a member read the staff notes of a record. |
| `Event\NotesExpired` | Dispatched after the retention deleted notes, with their count. |
| `Exception\AdminNotesExceptionInterface` | Every exception of the package. |
| `Exception\InvalidNote` | A member, an identifier, a record, a body, a scope, a page size or an array refused. |
| `Exception\NoteNotFound` | No such note, or one the member may not read. |
| `Exception\NoteAccessDenied` | The member may not do this to the notes of the record, without a reason. |
| `Exception\NoteLimitReached` | The most notes, or pinned notes, for a record. |
