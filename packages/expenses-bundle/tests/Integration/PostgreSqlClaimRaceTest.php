<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Integration;

use Override;
use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The race on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(Expenses::class)]
#[CoversClass(ExpenseClaim::class)]
#[Group('postgresql')]
final class PostgreSqlClaimRaceTest extends ServerClaimRaceTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
