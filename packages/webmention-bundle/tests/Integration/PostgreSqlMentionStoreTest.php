<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Integration;

use Doctrine\DBAL\Exception\DriverException;
use Override;
use Phil\WebmentionBundle\Infrastructure\Doctrine\DbalMentionStore;
use Phil\WebmentionBundle\Infrastructure\Doctrine\MentionTables;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The queue on PostgreSQL 17, at `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DbalMentionStore::class)]
#[CoversClass(MentionTables::class)]
#[Group('mysql')]
final class PostgreSqlMentionStoreTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }

    public function testAnAdmissionWaitsForTheOneNotYetCommitted(): void
    {
        $second = Web::mention('https://source.example/2', id: str_repeat('b', 32));
        $this->connection->beginTransaction();
        self::assertTrue(new DbalMentionStore($this->connection)->admit(Web::mention(), 1));
        $this->other->executeStatement("SET lock_timeout = '200ms'");

        try {
            new DbalMentionStore($this->other)->admit($second, 1);
            self::fail('Two admissions passed the ceiling together.');
        } catch (DriverException $driverException) {
            self::assertSame('55P03', $driverException->getSQLState());
        }

        $this->connection->commit();
        self::assertFalse(new DbalMentionStore($this->other)->admit($second, 1));
        self::assertSame(1, new DbalMentionStore($this->connection)->countDue());
    }
}
