<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Site;

/**
 * The history of the consents, found by address: a record is added, never changed. It outlives an unsubscription and an
 * erasure, for as long as the sender may have to prove the consent of a message it sent.
 */
interface ConsentRepository
{
    public function add(Site $site, string $emailKey, ConsentRecord $record): void;

    /**
     * @return list<ConsentRecord> every record of the address on the site, the oldest first
     */
    public function history(Site $site, string $emailKey): array;

    /**
     * Deletes the histories, each of an address on a list, whose last record is a withdrawal made before `$before`.
     *
     * @param int $limit the histories deleted at most, those withdrawn first
     *
     * @return int how many histories were deleted
     */
    public function purgeWithdrawnBefore(DateTimeImmutable $before, int $limit): int;
}
