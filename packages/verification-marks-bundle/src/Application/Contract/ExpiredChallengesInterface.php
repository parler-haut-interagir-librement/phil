<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Application\Contract;

use DateTimeImmutable;

/**
 * A store that removes the domain challenges past their expiry, which no proof can confirm any more but which still name
 * a subject and a domain. Each round of rechecks asks it to.
 */
interface ExpiredChallengesInterface
{
    /**
     * Removes the challenges whose expiry is at that instant or before it.
     *
     * @return int how many were removed
     */
    public function purgeExpiredChallenges(DateTimeImmutable $now): int;
}
