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
 * The watched carts on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`, whose update counts the rows it changes,
 * not those it matches.
 */
#[CoversClass(DbalWatchedCarts::class)]
#[CoversClass(AbandonedCartTables::class)]
#[CoversClass(Row::class)]
#[CoversClass(WatchedCart::class)]
#[Group('mysql')]
final class MySqlWatchedCartsTest extends ServerWatchedCartsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
