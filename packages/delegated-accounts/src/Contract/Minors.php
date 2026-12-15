<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Contract;

use DateTimeImmutable;

/**
 * Whether an account belongs to a minor at a moment, from the source the application keeps — such as
 * `phil/guardian-consent`, which keeps the day a member comes of age rather than their date of birth.
 */
interface Minors
{
    /**
     * Null when the application does not know: a guardian's delegation then does not hold.
     */
    public function isMinor(string $accountId, DateTimeImmutable $at): ?bool;
}
