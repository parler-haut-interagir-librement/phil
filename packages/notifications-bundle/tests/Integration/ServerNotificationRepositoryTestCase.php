<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\NotificationsBundle\Domain\Contract\MemberNotifications;
use Phil\NotificationsBundle\Domain\Contract\NotificationRepository;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalNotificationRepository;
use Phil\NotificationsBundle\Infrastructure\Doctrine\NotificationTables;
use Phil\NotificationsBundle\Tests\Unit\Infrastructure\RepositoryTestCase;

/**
 * The notifications on a real server: the table created from `NotificationTables`, dropped first.
 */
abstract class ServerNotificationRepositoryTestCase extends RepositoryTestCase
{
    /**
     * The environment variable with the URL of the server.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function repository(): MemberNotifications&NotificationRepository
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped('Start the servers with `phil-dev services up` and run `phil-dev services test` to run this test.');
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $table = NotificationTables::configure(Schema::editor()->create(), false, false, $connection->getDatabasePlatform())->getTable(NotificationTables::NOTIFICATIONS);
        $connection->executeStatement('DROP TABLE IF EXISTS '.NotificationTables::NOTIFICATIONS);
        $connection->createSchemaManager()->createTable($table);

        return new DbalNotificationRepository($connection);
    }
}
