<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\NotificationsBundle\Domain\Model\Notification;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalNotificationRepository;
use Phil\NotificationsBundle\Infrastructure\Doctrine\NotificationTables;
use Phil\NotificationsBundle\Tests\Unit\Infrastructure\DigestRunsTestCase;

/**
 * What the digest reads and records, on a real server.
 */
abstract class ServerDigestTestCase extends DigestRunsTestCase
{
    /**
     * The environment variable with the URL of the server.
     */
    abstract protected function variable(): string;

    public function testTheDigestReadsTheTypesAsked(): void
    {
        $connection = $this->connection();
        $table = NotificationTables::configure(Schema::editor()->create(), false, false, $connection->getDatabasePlatform())->getTable(NotificationTables::NOTIFICATIONS);
        $connection->executeStatement('DROP TABLE IF EXISTS '.NotificationTables::NOTIFICATIONS);
        $connection->createSchemaManager()->createTable($table);
        $repository = new DbalNotificationRepository($connection);
        $at = new DateTimeImmutable('2026-11-08 05:00:00 UTC');

        foreach (['a', 'b', 'c'] as $type) {
            $repository->record(new Notification($type, $type, '42', null, $at), false);
        }

        $kept = array_map(static fn (Notification $n): string => $n->id, $repository->undigested('42', $at, 10, ['c', 'a']));
        $connection->executeStatement('DROP TABLE '.NotificationTables::NOTIFICATIONS);

        self::assertSame(['a', 'c'], $kept);
    }

    #[Override]
    protected function connection(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped('Start the servers with `phil-dev services up` and run `phil-dev services test` to run this test.');
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
