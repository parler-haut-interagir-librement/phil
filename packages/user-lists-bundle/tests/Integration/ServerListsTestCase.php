<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\UserLists\Dbal\DbalUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Infrastructure\Doctrine\ListPresence;
use Phil\UserListsBundle\Infrastructure\Privacy\UserListsPrivacy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What the bundle reads itself of the library's tables, on a server: on how many lists of others a member is.
 */
abstract class ServerListsTestCase extends TestCase
{
    /** The tables of these tests only, since the server is shared with the tests of other packages. */
    private const string TABLE = 'phil_user_list_bundle_it';

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $url = getenv($this->variable());

        if (false === $url || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run the tests of this server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $this->drop();

        foreach (new DbalUserListsStore($connection, self::TABLE)->configureSchema(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->drop();
        $this->connection?->close();
        $this->connection = null;
    }

    public function testTheCountIsANumberAndTheCaseOfAnIdentifierCounts(): void
    {
        self::assertInstanceOf(Connection::class, $this->connection);
        $lists = new UserLists(new DbalUserListsStore($this->connection, self::TABLE), new MockClock('2026-12-26 12:00:00 UTC'));
        $presence = new ListPresence($this->connection, self::TABLE);
        $first = $lists->create('ada', new ListDefinition('First'))->id;
        $second = $lists->create('bob', new ListDefinition('Second'))->id;
        $lists->addMany('ada', $first, ['zoe', 'Zoe', 'zoé']);
        $lists->addMany('bob', $second, ['zoe', '42']);

        self::assertSame([2, 1, 1, 1, 0], array_map($presence->countOf(...), ['zoe', 'Zoe', 'zoé', '42', 'ZOE']));

        $privacy = new UserListsPrivacy($lists, self::TABLE, $presence);
        self::assertSame(['on_lists_of_others' => 2], $privacy->export(DataSubject::fromString('zoe')));
        $privacy->erase(DataSubject::fromString('zoe'));
        self::assertSame([], $privacy->export(DataSubject::fromString('zoe')));
        self::assertSame(['Zoe', 'zoé'], $lists->members('ada', $first));
    }

    private function drop(): void
    {
        foreach (['_member', '_owner', ''] as $suffix) {
            $this->connection?->executeStatement('DROP TABLE IF EXISTS '.self::TABLE.$suffix);
        }
    }
}
