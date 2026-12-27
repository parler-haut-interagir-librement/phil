<?php

declare(strict_types=1);

namespace Phil\ReviewsBundle\Tests\Integration;

use Override;
use Phil\ReviewsBundle\Infrastructure\Doctrine\ReviewTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4, at `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(ReviewTables::class)]
#[Group('mysql')]
final class MySqlReviewTablesTest extends ServerReviewTablesTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
