<?php

declare(strict_types=1);

namespace Phil\WaitlistBundle\Domain\Contract;

use Phil\WaitlistBundle\Domain\Model\Entry;

/**
 * Every entry of one participant, for their access and erasure requests. A port of its own, so that an application's
 * `EntryRepository` written before it still works.
 */
interface ParticipantEntries
{
    /**
     * @return list<Entry> of every list and every status, in the order they joined
     */
    public function ofParticipant(string $participant): array;

    /**
     * Deletes the entries, all or none.
     *
     * @param list<Entry> $entries
     */
    public function remove(array $entries): void;
}
