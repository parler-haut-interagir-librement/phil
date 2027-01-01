<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Integration;

use Override;
use Phil\Migration\Dbal\DbalPendingAnnouncements;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * On MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalPendingAnnouncements::class)]
final class MySqlPendingAnnouncementsTest extends ServerPendingAnnouncementsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }

    /**
     * The change of table closed the transaction DBAL still counts: the savepoint of the next one is lost.
     */
    #[Override]
    protected function failure(): string
    {
        return 'SAVEPOINT DOCTRINE_3 does not exist';
    }
}
