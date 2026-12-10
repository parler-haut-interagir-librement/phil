<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Integration;

use Override;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\AbandonedCartTables;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalWatchedCarts;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\Row;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The watched carts on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`, where an insert that fails on a
 * taken key aborts the transaction it runs in.
 */
#[CoversClass(DbalWatchedCarts::class)]
#[CoversClass(AbandonedCartTables::class)]
#[CoversClass(Row::class)]
#[CoversClass(WatchedCart::class)]
#[Group('postgresql')]
final class PostgreSqlWatchedCartsTest extends ServerWatchedCartsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
