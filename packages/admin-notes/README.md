# phil/admin-notes

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/admin-notes/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/admin-notes)

**Internal notes on any record of an application — a member, an order, a group, a request — kept apart from what the
person sees: "called on the 3rd, refund promised", "do not refund again", "asked us not to phone".**

phil/admin-notes attaches **notes** to any record the application names by a type and an identifier. A note is plain
text of up to 5 000 characters, line breaks kept, never Markdown nor HTML. It is one of two kinds:

- a **staff note**, read by the staff the application's access policy lets read the notes of that record;
- a **personal note**, read by its author alone: a moderator's own memo, or a member's private note on another
  member's profile.

The author changes their note. The staff who may write **pin** up to three notes on top of a record, where they show
first at every opening; a manager deletes any staff note. A record holds up to five hundred staff notes, and each
member up to five hundred personal notes on it.

- A note the member may not read reads as no note at all: its existence is never told.
- Every note written, changed, pinned, unpinned or deleted, and every read of a record's staff notes, is dispatched
  with identifiers only, for an audit log and the journal of who consulted the notes on a person.
- A retention deletes the notes last changed longer ago than a site keeps them.
- What a member wrote, and the staff notes on the record that stands for them, come out in the export of their data,
  without the names of the staff; their personal notes go with their account, and their name leaves their staff notes.

It is a plain PHP library on `psr/clock`, `psr/event-dispatcher` and `symfony/uid`. The notes live in a store behind
one interface, in memory for tests and scripts. It holds no state between calls and runs in a worker. The pages, the
database table, the EasyAdmin action and the mentions of colleagues belong to the application or to a bundle.

## Status

| Part | State |
|---|---|
| Staff and personal notes on any record, plain text of up to 5 000 characters | Implemented and tested |
| Access by the application's policy: read, write, manage; `StaffListPolicy` for small sites | Implemented and tested |
| The author edits; the author or a manager deletes; five hundred notes per record and scope | Implemented and tested |
| Up to three pinned notes per record, shown first | Implemented and tested |
| Pages of notes, pinned first, then newest first; a count for a badge | Implemented and tested |
| Events with identifiers only, reads of staff notes included | Implemented and tested |
| Retention, the export of a member's data, forgetting a member or a record | Implemented and tested |
| A draft read strictly from an array, with a fuzz target | Implemented and tested |
| In-memory store | Implemented and tested |
| A Symfony bundle: Doctrine store, voter, EasyAdmin "Notes" action and field, mentions | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the service. |
| [Notes](doc/notes.md) | What a note holds, who reads and changes it, its bounds, and the format a form or an API gives. |
| [Integrating a feature](doc/integrating.md) | The page of a record, the access policy, the audit log, retention, a member's data and erasure. |
| [Extension points](doc/extension-points.md) | The ports and events an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests, fuzz target and benchmark, and how to test code that reads notes. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/admin-notes
```

```php
use Phil\AdminNotes\AdminNotes;
use Phil\AdminNotes\InMemoryAdminNotesStore;
use Phil\AdminNotes\NoteDraft;
use Phil\AdminNotes\RecordRef;
use Phil\AdminNotes\StaffListPolicy;
use Symfony\Component\Clock\NativeClock;

$notes = new AdminNotes(new InMemoryAdminNotesStore(), new StaffListPolicy(['ada', 'bob']), new NativeClock());

$member = new RecordRef('member', '42');
$warning = $notes->add('ada', $member, new NoteDraft('Do not refund again: refunded twice in 2026.'));
$notes->pin('ada', $warning->id);
$notes->add('bob', $member, new NoteDraft("Called on the 3rd.\nWill call back Monday."));

$notes->notesOn('bob', $member);   // the pinned warning, then the call
$notes->count('carol', $member);   // 0: carol is not staff
```

## Requirements

PHP 8.5 or later with `ext-mbstring`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
