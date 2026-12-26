<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Integration;

use Override;
use Phil\CuratedListsBundle\Application\ListAdditions;
use Phil\CuratedListsBundle\Infrastructure\Privacy\CuratedListsPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * On PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(CuratedListsPrivacy::class)]
#[CoversClass(ListAdditions::class)]
#[Group('postgresql')]
final class PostgreSqlListsTest extends ServerListsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
