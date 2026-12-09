# Installation

```sh
composer require phil/admin-notes
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `psr/clock`, `psr/event-dispatcher` and
`symfony/uid`.

## Building the service

`AdminNotes` takes a store, an access policy, a PSR-20 clock and, optionally, a PSR-14 event dispatcher:

```php
use Phil\AdminNotes\AdminNotes;
use Symfony\Component\Clock\NativeClock;

$notes = new AdminNotes(
    $store,                 // an implementation of Contract\AdminNotesStoreInterface
    $policy,                // an implementation of Contract\NoteAccessPolicyInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives NoteAdded, NotesViewed and the others
);
```

- **The store** keeps the notes. `InMemoryAdminNotesStore` serves tests and scripts; an application keeps them in its
  database by implementing `Contract\AdminNotesStoreInterface`, as [Extension points](extension-points.md) describes.
- **The policy** says who reads, writes and manages the staff notes of a record. There is no default: a library that
  guessed would show the notes to the wrong people. `StaffListPolicy` names the staff and the managers, for scripts
  and small sites; [Integrating a feature](integrating.md#the-access-policy) shows one on the application's roles.
- **The clock** gives the moments a note is written, changed and pinned, and the start of the retention: a frozen
  one in tests.
- **The dispatcher** receives an event after each note written, changed, pinned, unpinned or deleted, each read of a
  record's staff notes and each retention run, with identifiers only. Without it, nothing is journaled.

The service holds no state between calls: one instance serves every request of a worker.
