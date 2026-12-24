<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Integration;

use Override;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalDigestRuns;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalNotificationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * MySQL: `phil-dev services test` gives it `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalDigestRuns::class)]
#[CoversClass(DbalNotificationRepository::class)]
#[Group('mysql')]
final class MySqlDigestTest extends ServerDigestTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
