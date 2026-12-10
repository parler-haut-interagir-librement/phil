<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Integration;

use Override;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalConsentLedger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The ledger of consents on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DbalConsentLedger::class)]
#[Group('postgresql')]
final class PostgreSqlConsentLedgerTest extends ServerConsentLedgerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
