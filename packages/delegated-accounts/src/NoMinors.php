<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts;

use DateTimeImmutable;
use Override;
use Phil\DelegatedAccounts\Contract\Minors;

/**
 * The source of an application that knows no ages: no guardian's delegation holds.
 */
final readonly class NoMinors implements Minors
{
    #[Override]
    public function isMinor(string $accountId, DateTimeImmutable $at): ?bool
    {
        return null;
    }
}
