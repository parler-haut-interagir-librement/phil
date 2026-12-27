<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Watch;

use DateTimeImmutable;

/**
 * Where the application keeps when each screen last asked for its page: a table with one row by screen, usually. It
 * holds the identifier of the screen and instants, never an address or a user agent.
 */
interface ScreenContacts
{
    /**
     * Keeps an instant for a screen, unless a later one is there.
     */
    public function record(string $screen, DateTimeImmutable $at): void;

    /**
     * When the screen last asked; `null` when it never did.
     */
    public function last(string $screen): ?DateTimeImmutable;

    /**
     * Takes the alert of one silence, in one atomic step.
     *
     * @param DateTimeImmutable $since the last contact the caller read
     *
     * @return bool `false` when another process took it, or the screen asked again since
     */
    public function claimAlert(string $screen, DateTimeImmutable $since): bool;
}
