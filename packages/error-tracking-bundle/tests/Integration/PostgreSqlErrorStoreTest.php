<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\ErrorTracking\ErrorEvent;
use Phil\ErrorTracking\ErrorGroup;
use Phil\ErrorTracking\ExceptionRecord;
use Phil\ErrorTracking\GroupStatus;
use Phil\ErrorTracking\Severity;
use Phil\ErrorTracking\Source;
use Phil\ErrorTrackingBundle\Infrastructure\Doctrine\DbalErrorStore;
use Phil\ErrorTrackingBundle\Infrastructure\Doctrine\ErrorTables;
use Phil\ErrorTrackingBundle\Tests\Unit\Fixture\RacingConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The store on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`: a failed statement there spoils the whole
 * transaction, the application's own writes included, unless a savepoint holds it.
 */
#[CoversClass(DbalErrorStore::class)]
#[Group('postgresql')]
final class PostgreSqlErrorStoreTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $url = getenv('PHIL_TEST_POSTGRESQL_URL');

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped('Set PHIL_TEST_POSTGRESQL_URL to run this test against a real server (phil-dev services up).');
        }

        $this->connection = DriverManager::getConnection(['wrapperClass' => RacingConnection::class] + new DsnParser(['postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        // Temporary tables: gone with the connection, and seen by no other test.
        $this->connection->executeStatement('CREATE TEMPORARY TABLE app_order (id INT)');

        foreach (ErrorTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement(str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', $sql));
        }
    }

    public function testTheRaceOfTwoFirstEventsLeavesTheTransactionOfTheApplicationUsable(): void
    {
        $store = new DbalErrorStore($this->connection);

        $this->connection->transactional(function () use ($store): void {
            $this->connection->executeStatement('INSERT INTO app_order VALUES (1)');
            $store->save($this->group(), $this->event('1.0.0'));
            $this->connection->executeStatement('INSERT INTO app_order VALUES (2)');
        });

        self::assertSame(2, $this->connection->fetchOne('SELECT COUNT(*) FROM app_order'));
        self::assertSame('E: m', $store->find(str_repeat('a', 64))?->title);
        self::assertCount(1, $store->events(str_repeat('a', 64), 10));
    }

    public function testAMissingTableLeavesTheTransactionOfTheApplicationUsable(): void
    {
        $this->connection->executeStatement('DROP TABLE phil_error_group');
        $store = new DbalErrorStore($this->connection);

        $this->connection->transactional(function () use ($store): void {
            foreach ([static fn (): ?ErrorGroup => $store->find('a'), fn () => $store->save($this->group())] as $call) {
                try {
                    $call();
                    self::fail('A missing table was not noticed.');
                } catch (TableNotFoundException) {
                    $this->connection->executeStatement('INSERT INTO app_order VALUES (1)');
                }
            }
        });

        self::assertSame(2, $this->connection->fetchOne('SELECT COUNT(*) FROM app_order'));
    }

    public function testAnEventIsCountedAndAGroupRegresses(): void
    {
        $store = new DbalErrorStore($this->connection);
        $store->save($this->group());
        $store->saveStatus($this->group()->resolve());

        $read = $this->kept($store);

        self::assertTrue($store->addEvent($read, $this->event('1.1.0')));
        self::assertFalse($store->addEvent($read, $this->event(null)));
        $kept = $this->kept($store);
        self::assertSame([GroupStatus::Regressed, 3, '1.1.0'], [$kept->status, $kept->timesSeen, $kept->lastRelease]);
        self::assertEquals(new DateTimeImmutable('2026-11-08T11:00:00+00:00'), $kept->lastSeen);
    }

    private function kept(DbalErrorStore $store): ErrorGroup
    {
        return $store->find(str_repeat('a', 64)) ?? throw new RuntimeException('No such group.');
    }

    private function group(): ErrorGroup
    {
        return new ErrorGroup(str_repeat('a', 64), 'E: m', null, GroupStatus::Open, 1, new DateTimeImmutable('2026-11-08T10:00:00+00:00'), new DateTimeImmutable('2026-11-08T10:00:00+00:00'), '1.0.0');
    }

    private function event(?string $release): ErrorEvent
    {
        return new ErrorEvent(str_repeat('e', 32), new DateTimeImmutable('2026-11-08T11:00:00+00:00'), Source::Http, Severity::Error, [new ExceptionRecord('E', 'm')], $release);
    }
}
