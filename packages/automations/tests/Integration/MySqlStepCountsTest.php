<?php

declare(strict_types=1);

namespace Phil\Automations\Tests\Integration;

use Override;
use Phil\Automations\Dbal\DbalStepCounts;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The DBAL counts on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalStepCounts::class)]
final class MySqlStepCountsTest extends ServerStepCountsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
