<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Integration;

use Override;
use Phil\Migration\Dbal\DbalPendingAnnouncements;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * On MariaDB 11.8, read from `PHIL_TEST_MARIADB_URL`.
 */
#[CoversClass(DbalPendingAnnouncements::class)]
final class MariaDbPendingAnnouncementsTest extends ServerPendingAnnouncementsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MARIADB_URL';
    }

    /**
     * As on MySQL, the change of table closed the transaction DBAL still counts.
     */
    #[Override]
    protected function failure(): string
    {
        return 'SAVEPOINT DOCTRINE_3 does not exist';
    }
}
