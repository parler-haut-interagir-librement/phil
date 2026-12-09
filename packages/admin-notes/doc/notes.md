# Notes

## What a note holds

| Field | What it is |
|---|---|
| `id` | A ULID the library gives, whose time is the moment the note was written. |
| `record` | The `RecordRef` the note is on: a type such as `member`, `order` or `ticket`, and an identifier. |
| `scope` | `Scope::Staff` or `Scope::Personal`. |
| `author` | The member who wrote it; null once that member was forgotten. |
| `body` | Plain text of 1 to 5 000 characters, line breaks kept. |
| `createdAt`, `updatedAt` | When it was written and last changed; `isEdited()` tells them apart. |
| `pinnedAt` | When it was pinned on top of its record, or null; `isPinned()`. |

The record is pointed to, never copied: the application gives the same `RecordRef` for the same record every time.
Its type is 1 to 32 lowercase letters, digits, `_` or `-`, starting with a letter; its identifier 1 to 191 bytes of
printable UTF-8. A member is a stable identifier of the application, 1 to 191 bytes, never an email address.

## The body

The body is plain text. It is trimmed and its line endings made `\n`; a control character other than a line break —
a tab, a bell, a bidirectional override, a zero-width character — is refused, so that a note cannot hide text or
reverse what a colleague reads. It is never Markdown nor HTML: a template shows it escaped, with its line breaks as
breaks (`{{ note.body|nl2br }}` after Twig's escaping).

A site that keeps sensitive categories of notes, such as health or a complaint, encrypts the body in its store with
Symfony's KeyManagement; the library never sees the key.

## Who reads and changes a note

| Action | Staff note | Personal note |
|---|---|---|
| Read | whoever the policy lets read the record's notes | its author |
| Write | whoever the policy lets write there | any member |
| Change the body | its author, while the policy still lets them write | its author |
| Pin, unpin | whoever the policy lets write there | its author |
| Delete | its author while they may write, or whoever the policy lets manage | its author |

A note the member may not read throws `Exception\NoteNotFound`, the same as a note that does not exist. An action the
member may not take on a note they read throws `Exception\NoteAccessDenied`, which names no reason. The policy is asked
at each call: a member who left the staff stops reading the staff notes at once, and cannot change the ones they
wrote.

## Order and pages

`notesOn()` gives the notes of a record the member reads, staff and their own personal notes together. The first page
starts with the pinned notes, last pinned first, then gives the others newest first. A page holds 1 to 100 notes, 50
by default; the next one starts after the last unpinned note of the page before:

```php
$page = $notes->notesOn($member, $record, 20);
$next = $notes->notesOn($member, $record, 20, end($page)->id);
```

Pinned notes come on the first page only, whatever its size.

## Bounds

| Bound | Value | Past it |
|---|---|---|
| Body | 1 to 5 000 characters | `Exception\InvalidNote` |
| Staff notes on one record | 500 (`AdminNotes::MAX_NOTES`) | `Exception\NoteLimitReached` |
| One member's personal notes on one record | 500 | `Exception\NoteLimitReached` |
| Pinned notes on one record, per scope and member | 3 (`AdminNotes::MAX_PINNED`) | `Exception\NoteLimitReached` |
| Notes in a page | 1 to 100 (`AdminNotes::MAX_PAGE`) | `Exception\InvalidNote` |

## From a form or an API

`NoteDraft::fromArray()` reads what a form, an API request or an import gives, strictly:

```json
{"body": "Called on the 3rd, refund promised.", "scope": "staff"}
```

`body` is a string; `scope` is `staff`, the default, or `personal`; any other key is refused with
`Exception\InvalidNote`. `toArray()` gives the same array back.
