<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Contract;

use DateTimeImmutable;
use Phil\ReleaseNotes\Audience;
use Phil\ReleaseNotes\ReleaseNote;

/**
 * Where the announced notes are kept. `InMemoryReleaseNotesStore` keeps them for tests; an application keeps them in
 * its database, one row per note, indexed on the locale, the audience and the date.
 *
 * Every moment given is in UTC, and is read back in UTC: a column that keeps no timezone, read in that of the server,
 * would move the note.
 */
interface ReleaseNotesStore
{
    /**
     * Keeps a note; tells whether it was new, false when a note of the same identifier is already kept.
     */
    public function add(ReleaseNote $note): bool;

    /**
     * The latest notes of a locale for the audiences given, newest first; notes of the same moment in the order they
     * were kept, the last kept first.
     *
     * @param non-empty-list<Audience> $audiences
     * @param positive-int             $limit
     *
     * @return list<ReleaseNote>
     */
    public function latest(string $locale, array $audiences, int $limit): array;

    /**
     * How many notes of a locale for the audiences given were announced after the moment given, all of them when
     * there is none.
     *
     * @param non-empty-list<Audience> $audiences
     */
    public function countSince(string $locale, array $audiences, ?DateTimeImmutable $since): int;
}
