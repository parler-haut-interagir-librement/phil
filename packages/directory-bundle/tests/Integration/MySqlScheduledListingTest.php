<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Integration;

use Override;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Tests\Fixture\ServerDatabase;
use Phil\DirectoryBundle\Tests\Functional\ScheduledListingTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A scheduled listing on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(Directory::class)]
final class MySqlScheduledListingTest extends ScheduledListingTestCase
{
    #[Override]
    protected static function databaseUrl(): string
    {
        return ServerDatabase::fresh('PHIL_TEST_MYSQL_URL', 'scheduled');
    }
}
