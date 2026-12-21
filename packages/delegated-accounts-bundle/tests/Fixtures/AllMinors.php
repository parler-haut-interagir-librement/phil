<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Fixtures;

use DateTimeImmutable;
use Override;
use Phil\DelegatedAccounts\Contract\Minors;

/**
 * An application in which every account belongs to a minor.
 */
final class AllMinors implements Minors
{
    #[Override]
    public function isMinor(string $accountId, DateTimeImmutable $at): bool
    {
        return true;
    }
}
