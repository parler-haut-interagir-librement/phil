<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The calendar on MySQL 8.4, or MariaDB, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversNamespace('Phil\EditorialCalendarBundle')]
#[Group('mysql')]
final class MySqlEditorialCalendarTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
