<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Infrastructure\Doctrine\DbalMentionStore;
use Phil\WebmentionBundle\Infrastructure\Doctrine\MentionTables;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\TestCase;

/**
 * The queue on a real server, read from the environment: a mention admitted while another connection holds the lock of
 * the queue waits for it.
 */
abstract class ServerTestCase extends TestCase
{
    protected Connection $connection;

    protected Connection $other;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $parameters = new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url);
        $this->connection = DriverManager::getConnection($parameters);
        $this->other = DriverManager::getConnection($parameters);
        $this->connection->executeStatement('DROP TABLE IF EXISTS '.MentionTables::MENTIONS);

        foreach (MentionTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->other->close();
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.MentionTables::MENTIONS);
            $this->connection->close();
        }
    }

    public function testOneOfTwoAttemptsStarts(): void
    {
        new DbalMentionStore($this->connection)->save(Web::mention());
        new DbalMentionStore($this->connection)->save(Web::mention('https://source.example/2', id: str_repeat('b', 32), time: '2026-12-05 10:01:00'));

        self::assertSame(1, new DbalMentionStore($this->connection)->attempt(Web::ID, Web::at('2026-12-05 10:10:00'), Web::at('2026-12-05 10:05:00')));
        self::assertSame(0, new DbalMentionStore($this->other)->attempt(Web::ID, Web::at('2026-12-05 10:10:00'), Web::at('2026-12-05 10:05:00')));
        self::assertSame([str_repeat('b', 32), Web::ID], array_map(static fn (Mention $mention): string => $mention->id, new DbalMentionStore($this->other)->due(10)));
        self::assertSame(2, new DbalMentionStore($this->other)->attempt(Web::ID, Web::at('2026-12-05 10:15:00'), Web::at('2026-12-05 10:10:00')));
    }

    public function testAChangeReadsWhatAnotherConnectionDecided(): void
    {
        $store = new DbalMentionStore($this->connection);
        $store->save(Web::mention());

        $found = $store->find(Web::ID);
        new DbalMentionStore($this->other)->change(Web::ID, static fn (Mention $kept): Mention => $kept->decided(false));

        self::assertSame(MentionStatus::Refused, $store->change(Web::ID, static fn (Mention $kept): Mention => $kept->unreachable())?->status);
        self::assertTrue($store->admit($found?->resent() ?? self::fail(), 1));
        self::assertSame(MentionStatus::Refused, $store->find(Web::ID)?->status);

        new DbalMentionStore($this->other)->remove(Web::ID);
        self::assertNull($store->change(Web::ID, static fn (Mention $kept): Mention => $kept));
        self::assertSame(0, $store->countDue());
    }

    public function testAMentionThatDidNotChangeIsSaved(): void
    {
        $store = new DbalMentionStore($this->connection);
        $store->save(Web::mention()->decided(true));
        $store->save(Web::mention()->decided(true));
        $store->change(Web::ID, static fn (Mention $kept): Mention => $kept->decided(true));

        self::assertEquals(Web::mention()->decided(true), $store->find(Web::ID));
    }

    public function testTheQueueIsBounded(): void
    {
        self::assertTrue(new DbalMentionStore($this->connection)->admit(Web::mention(), 1));
        self::assertFalse(new DbalMentionStore($this->other)->admit(Web::mention('https://source.example/2', id: str_repeat('b', 32)), 1));
        self::assertTrue(new DbalMentionStore($this->other)->admit(Web::mention('https://source.example/2', id: str_repeat('b', 32)), 2));
        self::assertSame(2, new DbalMentionStore($this->connection)->countDue());
    }
}
