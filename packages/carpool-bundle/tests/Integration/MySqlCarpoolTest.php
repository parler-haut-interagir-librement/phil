<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The carpool on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversNamespace('Phil\CarpoolBundle')]
#[Group('mysql')]
final class MySqlCarpoolTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
