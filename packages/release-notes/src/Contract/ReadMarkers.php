<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Contract;

use DateTimeImmutable;

/**
 * When each member last read the notes. The application keeps it in the member's own settings, beside their other
 * preferences: it is a setting the member made, not a record of what they read. `InMemoryReadMarkers` keeps it for
 * tests.
 *
 * The moment given is in UTC, and is read back in UTC: a column that keeps no timezone, read in that of the server,
 * would leave notes unread for hours.
 */
interface ReadMarkers
{
    /**
     * When the member last read the notes, null when they never did.
     */
    public function lastRead(string $member): ?DateTimeImmutable;

    public function markRead(string $member, DateTimeImmutable $at): void;
}
