<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Integration;

use Override;
use Phil\DirectoryBundle\Domain\Model\Listing;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The upgrade from 0.4 on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(Listing::class)]
final class MySqlUpgradeTest extends UpgradeTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }

    #[Override]
    protected function platform(): string
    {
        return 'mysql';
    }

    #[Override]
    protected function heading(): string
    {
        return 'MySQL and MariaDB';
    }
}
