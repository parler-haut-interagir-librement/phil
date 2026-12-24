<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Application\Contract;

use Phil\FormsBundle\Domain\Model\Entry;

/**
 * What the personal links keep about the people they were sent to, whether they answered or not: read by an access
 * request, deleted by an erasure and by the retention.
 */
interface LinkRecords
{
    /**
     * The invitations of the person, the oldest first, as an access request shows them: never the digest of a link.
     *
     * @return list<array<string, string|int|null>>
     */
    public function about(string $recipient): array;

    /**
     * Deletes the invitations of the person, whose links open nothing any more.
     */
    public function erase(string $recipient): void;

    /**
     * Deletes the invitations these entries answered: they name the person and the day of the answer.
     */
    public function eraseAnsweredBy(Entry ...$entries): void;

    /**
     * Deletes the invitations whose link has expired.
     *
     * @return int how many invitations were deleted
     */
    public function purge(int $limit): int;
}
