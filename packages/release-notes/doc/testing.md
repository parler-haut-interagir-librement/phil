# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the strict reading of a note, its
tags and their order, its bounds and the line it reads back from; the identifier of a note and its locale; a run of
`phil/migration`'s announcer recorded through `RecordingPublisher`, its titles left out, its notes kept once and its
other transports passed on; the panel's pages by locale and audience, the unread count and marking read; the
changelog; and the in-memory store. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `release-note-line`, under `tests/Fuzz`, gives the note reader any line: it is no note, a note within
its bounds, or refused with `InvalidReleaseNote`, and a note reads back the same from its own line. The benchmark
`ReleaseNotesBench` measures the badge and the first page over two thousand notes, and a release of five hundred notes
recorded as a run announces it.

## Testing code that reads notes

Build `WhatsNew` on an `InMemoryReleaseNotesStore` and `InMemoryReadMarkers` with Symfony's `MockClock`, and record
the notes through `RecordingPublisher`:

```php
$store = new InMemoryReleaseNotesStore();
$clock = new MockClock('2026-12-05 10:00:00');
$whatsNew = new WhatsNew($store, new InMemoryReadMarkers(), $clock);

new RecordingPublisher($store, ['notes' => 'en'], $clock)->publish('notes', "* A new calendar.\n* [fixed] Dates in the past are refused.");

self::assertSame(2, $whatsNew->unread('ada', 'en', Audience::Members));
$whatsNew->markAllRead('ada');
self::assertSame(0, $whatsNew->unread('ada', 'en', Audience::Members));
```
