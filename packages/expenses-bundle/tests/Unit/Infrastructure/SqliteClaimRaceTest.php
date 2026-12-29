<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Infrastructure;

use Doctrine\ORM\EntityManager;
use Override;
use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Tests\Integration\ClaimRaceTestCase;
use Phil\ExpensesBundle\Tests\Unit\Support\Database;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The race without a server: two entity managers, which share nothing but the connection to the database in memory.
 */
#[CoversClass(Expenses::class)]
#[CoversClass(ExpenseClaim::class)]
final class SqliteClaimRaceTest extends ClaimRaceTestCase
{
    private ?EntityManager $first = null;

    #[Override]
    protected function entityManager(): EntityManager
    {
        if (!$this->first instanceof EntityManager) {
            return $this->first = Database::entityManager();
        }

        return new EntityManager($this->first->getConnection(), $this->first->getConfiguration());
    }
}
