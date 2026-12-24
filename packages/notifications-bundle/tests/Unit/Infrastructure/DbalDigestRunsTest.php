<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalDigestRuns;
use Phil\NotificationsBundle\Infrastructure\Doctrine\NotificationSchemaListener;
use Phil\NotificationsBundle\Infrastructure\Doctrine\NotificationTables;
use Phil\NotificationsBundle\Tests\Unit\Fixture\RacingConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DbalDigestRuns::class)]
#[CoversClass(NotificationTables::class)]
#[CoversClass(NotificationSchemaListener::class)]
final class DbalDigestRunsTest extends DigestRunsTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rivals(): iterable
    {
        yield 'an earlier sweep' => ['2026-11-08 04:59:59', '2026-11-08 05:00:00'];
        yield 'a later sweep' => ['2026-11-08 05:00:01', '2026-11-08 05:00:01'];
    }

    #[DataProvider('rivals')]
    public function testTheLaterOfTwoFirstSweepsStays(string $rival, string $kept): void
    {
        $connection = $this->created();
        self::assertInstanceOf(RacingConnection::class, $connection);
        $connection->beforeTransaction = static fn (): int|string => $connection->executeStatement(\sprintf("INSERT INTO %s VALUES ('daily', '%s')", NotificationTables::DIGEST_RUNS, $rival));

        $connection->beginTransaction();

        $runs = new DbalDigestRuns($connection);
        $runs->record(DigestFrequency::Daily, new DateTimeImmutable('2026-11-08 05:00:00 UTC'));

        $connection->commit();

        self::assertEquals(new DateTimeImmutable($kept.' UTC'), $runs->coveredUntil(DigestFrequency::Daily));
    }

    public function testOnlyTheFirstSweepInsertsARow(): void
    {
        $connection = $this->created();
        self::assertInstanceOf(RacingConnection::class, $connection);
        $runs = new DbalDigestRuns($connection);
        $runs->record(DigestFrequency::Daily, new DateTimeImmutable('2026-11-08 05:00:00 UTC'));

        $inserts = 0;
        $connection->beforeTransaction = static function () use (&$inserts): void {
            ++$inserts;
        };

        $runs->record(DigestFrequency::Daily, new DateTimeImmutable('2026-11-07 05:00:00 UTC'));
        $runs->record(DigestFrequency::Daily, new DateTimeImmutable('2026-11-09 05:00:00 UTC'));

        self::assertSame(0, $inserts);
    }

    public function testTheTableIsLeftOutWithoutTheStore(): void
    {
        $connection = $this->connection();
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        foreach ([true, false] as $kept) {
            $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
            new NotificationSchemaListener($connection, false, false, $kept)->postGenerateSchema($event);
            self::assertSame($kept, $event->getSchema()->hasTable(NotificationTables::DIGEST_RUNS));
        }

        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new NotificationSchemaListener($connection)->postGenerateSchema($event);
        $table = $event->getSchema()->getTable(NotificationTables::DIGEST_RUNS);

        self::assertSame(16, $table->getColumn('frequency')->getLength());
        self::assertSame(['datetime_utc_immutable', true], [$table->getColumn('covered_until')->getTypeName(), $table->getColumn('covered_until')->getNotnull()]);
        self::assertSame(['frequency'], array_map(static fn (object $name): string => $name->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
    }

    #[Override]
    protected function connection(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => RacingConnection::class]);
    }
}
