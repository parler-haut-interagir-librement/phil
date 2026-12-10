<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Integration;

use Override;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalConsentLedger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The ledger of consents on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalConsentLedger::class)]
#[Group('mysql')]
final class MySqlConsentLedgerTest extends ServerConsentLedgerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
