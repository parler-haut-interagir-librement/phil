<?php

declare(strict_types=1);

namespace Phil\ReviewsBundle\Tests\Integration;

use Override;
use Phil\ReviewsBundle\Infrastructure\Doctrine\ReviewTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on PostgreSQL 17, at `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(ReviewTables::class)]
#[Group('postgresql')]
final class PostgreSqlReviewTablesTest extends ServerReviewTablesTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
