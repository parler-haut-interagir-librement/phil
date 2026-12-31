<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Integration;

use Override;
use Phil\DirectoryBundle\Domain\Model\Listing;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The upgrade from 0.4 on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(Listing::class)]
final class PostgreSqlUpgradeTest extends UpgradeTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }

    #[Override]
    protected function platform(): string
    {
        return 'postgresql';
    }

    #[Override]
    protected function heading(): string
    {
        return 'PostgreSQL';
    }
}
