<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Integration;

use Override;
use Phil\Migration\Dbal\DbalPendingAnnouncements;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * On PostgreSQL, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DbalPendingAnnouncements::class)]
final class PostgreSqlPendingAnnouncementsTest extends ServerPendingAnnouncementsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
