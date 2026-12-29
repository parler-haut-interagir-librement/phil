<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Integration;

use Override;
use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The race on MySQL 8.4 or MariaDB, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(Expenses::class)]
#[CoversClass(ExpenseClaim::class)]
#[Group('mysql')]
final class MySqlClaimRaceTest extends ServerClaimRaceTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
