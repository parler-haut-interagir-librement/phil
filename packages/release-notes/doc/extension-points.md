# Extension points

The library declares no service: an application builds `RecordingPublisher` and `WhatsNew` with its store and its read
markers — see [Installation](installation.md).

## `Contract\ReleaseNotesStore`

Where the notes are kept. `InMemoryReleaseNotesStore` keeps them for tests.

| Method | Contract |
|---|---|
| `add(ReleaseNote $note): bool` | Keeps the note; false, and nothing kept, when a note of the same identifier is already there |
| `latest(string $locale, array $audiences, int $limit): array` | The notes of the locale for the audiences given, newest first, the last kept first among notes of the same moment, `$limit` at most |
| `countSince(string $locale, array $audiences, ?DateTimeImmutable $since): int` | How many notes of the locale for the audiences given were announced strictly after `$since`, all of them when it is null |

A store in a database keeps one row per note: the identifier as the primary key, the locale, the category, the
audience, the text, the moment and an auto-incremented sequence, with an index on the locale, the audience, the moment
and the sequence. The notes of one run share a moment: only the sequence, sorted down after it, gives the last kept
first.

Every moment is given in UTC and must be read back in UTC, here and in the read markers below. A column that keeps no
timezone, read in that of the server, moves the notes and leaves the badge on for hours: with Doctrine, keep both moments
in a `datetime_utc_immutable` column, or run PHP in UTC.

## `Contract\ReadMarkers`

When each member last read the notes. `InMemoryReadMarkers` keeps it for tests.

| Method | Contract |
|---|---|
| `lastRead(string $member): ?DateTimeImmutable` | The moment the member last read, null when they never did |
| `markRead(string $member, DateTimeImmutable $at): void` | Keeps the moment, in place of the one before |

An application keeps it in the member's settings, beside their other preferences, so that it leaves with their
account and comes out in the export of their data.

## Choices

| Point | How |
|---|---|
| The transports recorded and their locales | The second argument of `RecordingPublisher` |
| Where the other transports go | The fourth argument of `RecordingPublisher`, `ChatterPublisher` or any `Publisher` |
| How many notes a page holds | The third argument of `WhatsNew::latest()`, 1 to 100 |
| The headings of the changelog | The second and third arguments of `Changelog::section()` |
| The name, locale and channel of a feed | The arguments of `Feed\ReleaseNotesFeed` |

## Stability

The package is in alpha: a minor version may change any public type, the two contracts and the syntax of a note among
them, and its CHANGELOG says how.
