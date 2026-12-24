<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Integration;

use Override;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalDigestRuns;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalNotificationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * PostgreSQL: `phil-dev services test` gives it `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DbalDigestRuns::class)]
#[CoversClass(DbalNotificationRepository::class)]
#[Group('postgresql')]
final class PostgreSqlDigestTest extends ServerDigestTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
