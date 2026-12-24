<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalDigestRuns;
use Phil\NotificationsBundle\Infrastructure\Doctrine\NotificationTables;
use PHPUnit\Framework\TestCase;

abstract class DigestRunsTestCase extends TestCase
{
    abstract protected function connection(): Connection;

    public function testEachFrequencyKeepsItsLatestSweep(): void
    {
        $runs = new DbalDigestRuns($this->created());
        self::assertNull($runs->coveredUntil(DigestFrequency::Daily));

        $runs->record(DigestFrequency::Daily, new DateTimeImmutable('2026-11-08 07:00:00 +02:00'));
        $runs->record(DigestFrequency::Weekly, new DateTimeImmutable('2026-11-02 05:00:00 UTC'));
        self::assertEquals(new DateTimeImmutable('2026-11-08 05:00:00 UTC'), $runs->coveredUntil(DigestFrequency::Daily));

        $runs->record(DigestFrequency::Daily, new DateTimeImmutable('2026-11-09 05:00:00 UTC'));
        $runs->record(DigestFrequency::Daily, new DateTimeImmutable('2026-11-07 05:00:00 UTC'));
        $runs->record(DigestFrequency::Daily, new DateTimeImmutable('2026-11-09 05:00:00 UTC'));

        self::assertEquals(new DateTimeImmutable('2026-11-09 05:00:00 UTC'), $runs->coveredUntil(DigestFrequency::Daily));
        self::assertEquals(new DateTimeImmutable('2026-11-02 05:00:00 UTC'), $runs->coveredUntil(DigestFrequency::Weekly));
    }

    protected function created(): Connection
    {
        $connection = $this->connection();
        $table = NotificationTables::configure(Schema::editor()->create(), false, false, $connection->getDatabasePlatform())->getTable(NotificationTables::DIGEST_RUNS);
        $connection->executeStatement('DROP TABLE IF EXISTS '.NotificationTables::DIGEST_RUNS);
        $connection->createSchemaManager()->createTable($table);

        return $connection;
    }
}
