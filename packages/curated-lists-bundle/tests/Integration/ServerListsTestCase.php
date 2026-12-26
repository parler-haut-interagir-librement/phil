<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\AnyMemberPolicy;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Application\ListAdditions;
use Phil\CuratedListsBundle\Infrastructure\Privacy\CuratedListsPrivacy;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What the bundle asks of the library's store, on a server: the additions to several lists, some refused, then the
 * export and the erasure.
 */
abstract class ServerListsTestCase extends TestCase
{
    /** The tables of these tests only, since the server is shared with the tests of other packages. */
    private const string TABLE = 'phil_curated_list_bundle_it';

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

        foreach (new DbalCuratedListsStore($connection, self::TABLE)->configureSchema(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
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

    public function testAdditionsRefusedOnOneListStayOnTheOthersUntilTheMemberIsErased(): void
    {
        self::assertInstanceOf(Connection::class, $this->connection);
        $lists = new CuratedLists(new DbalCuratedListsStore($this->connection, self::TABLE), new MockClock('2026-12-26 12:00:00 UTC'), null, new AnyMemberPolicy());
        $additions = new ListAdditions($lists);
        $game = new ItemRef('game', 'club/échecs');
        $holds = $lists->create('ada', new ListDefinition('Holds it'))->id;
        $lists->add('ada', $holds, $game);
        $gone = $lists->create('ada', new ListDefinition('Gone'))->id;
        $lists->delete('ada', $gone);
        $own = $lists->create('ada', new ListDefinition('Own'))->id;
        $open = $lists->create('bob', new ListDefinition('Open', '', Access::Open))->id;
        $lists->add('bob', $open, new ItemRef('game', '42'));

        $refused = $additions->add('ada', $game, 'Très bon', [$holds, $gone, $own, $open]);
        self::assertSame([$holds => InvalidCuratedList::class, $gone => ListNotFound::class], array_map(get_class(...), $refused));

        $additions->start('ada', $game, '', new ListDefinition('New'));
        self::assertSame(['Holds it', 'Own', 'Open', 'New'], array_map(static fn (CuratedList $list): string => $list->definition->title, $lists->listsContaining('ada', $game)));

        $lists->move('bob', $open, $lists->entries('bob', $open)[1]->id, 1);
        self::assertSame([['club/échecs', 'Très bon'], ['42', '']], $this->entries($lists, $open));

        $lists->inviteCollaborator('bob', $open, 'ada');
        $lists->acceptInvitation('ada', $open);
        $lists->annotate('ada', $open, $lists->entries('bob', $open)[1]->id, 'By ada');

        $privacy = new CuratedListsPrivacy($lists, self::TABLE);
        $export = $privacy->export(DataSubject::fromString('ada'));
        self::assertSame(['lists', 'contributions', 'collaborations'], array_keys($export));
        self::assertSame([$open], $export['collaborations']);

        $privacy->erase(DataSubject::fromString('ada'));
        self::assertSame([], $privacy->export(DataSubject::fromString('ada')));
        self::assertSame([['42', '']], $this->entries($lists, $open));
    }

    /**
     * @return list<array{string, string}>
     */
    private function entries(CuratedLists $lists, string $list): array
    {
        return array_map(static fn (Entry $entry): array => [$entry->item->id, $entry->note], $lists->entries('bob', $list));
    }

    private function drop(): void
    {
        foreach (['_collaborator', '_entry', '_owner', ''] as $suffix) {
            $this->connection?->executeStatement('DROP TABLE IF EXISTS '.self::TABLE.$suffix);
        }
    }
}
