<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\BookingBundle\Domain\Model\TimeProposal;

/**
 * Where the proposals of times are kept.
 */
interface TimeProposalRepository
{
    public function get(string $id): ?TimeProposal;

    public function save(TimeProposal $proposal): void;

    /**
     * Marks an open proposal accepted, in a single conditional update: of two answers at once, one gets it.
     *
     * @return bool whether this answer got it
     */
    public function claim(string $id, DateTimeImmutable $now): bool;

    /**
     * Opens again a proposal claimed for a booking that was refused.
     */
    public function reopen(string $id): void;

    /**
     * Deletes those that expired before a moment.
     *
     * @return int how many
     */
    public function purge(DateTimeImmutable $before): int;
}
