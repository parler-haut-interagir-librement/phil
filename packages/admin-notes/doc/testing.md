# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the identifiers and records, the
strict reading of a draft and its bounds, who reads, writes, edits, pins and deletes a note of each scope as the
policy changes, the limits, the order and pages of a record's notes, the count, the events and when they are
dispatched, the retention, the export of a member's data, forgetting a member or a record, and the in-memory store.
In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `admin-note-draft`, under `tests/Fuzz`, gives the draft reader any JSON: a draft is read within its
bounds or refused with `InvalidNote`, keeps no control character but a line break, no carriage return and no white
space around its body, and reads back the same. The benchmark `AdminNotesBench` measures the first page and the count
of a record holding five hundred staff notes, three of them pinned, and a long draft read from an array.

## Testing code that reads notes

Build `AdminNotes` on an `InMemoryAdminNotesStore` with a `StaffListPolicy` and Symfony's `MockClock`:

```php
$notes = new AdminNotes(new InMemoryAdminNotesStore(), new StaffListPolicy(['ada']), new MockClock('2026-12-05 10:00:00'));

$notes->add('ada', new RecordRef('member', '42'), new NoteDraft('Called.'));

self::assertSame(1, $notes->count('ada', new RecordRef('member', '42')));
self::assertSame(0, $notes->count('carol', new RecordRef('member', '42')));
```
