<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Infrastructure;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Schema;
use Phil\AccessibilityInfo\Level;
use Phil\AccessibilityInfoBundle\Domain\Contract\AccessNeedsStore;
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoTables;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\DbalAccessNeedsStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\DbalInfoStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Memory\InMemoryAccessNeedsStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Memory\InMemoryInfoStore;
use Phil\AccessibilityInfoBundle\Tests\Unit\Fixture\Infos;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The stores in memory and in their tables, on SQLite, held to the same behaviour.
 */
#[CoversClass(InMemoryInfoStore::class)]
#[CoversClass(InMemoryAccessNeedsStore::class)]
#[CoversClass(DbalInfoStore::class)]
#[CoversClass(DbalAccessNeedsStore::class)]
#[CoversClass(AccessibilityInfoTables::class)]
final class StoresTest extends TestCase
{
    /**
     * @return iterable<string, array{Closure(): InfoStore}>
     */
    public static function infoStores(): iterable
    {
        yield 'memory' => [static fn (): InfoStore => new InMemoryInfoStore()];
        yield 'DBAL' => [static fn (): InfoStore => new DbalInfoStore(self::connection())];
    }

    /**
     * @return iterable<string, array{Closure(): AccessNeedsStore}>
     */
    public static function needsStores(): iterable
    {
        yield 'memory' => [static fn (): AccessNeedsStore => new InMemoryAccessNeedsStore()];
        yield 'DBAL' => [static fn (): AccessNeedsStore => new DbalAccessNeedsStore(self::connection())];
    }

    /**
     * @param Closure(): InfoStore $store
     */
    #[DataProvider('infoStores')]
    public function testTheInformationIsSavedReplacedAndRemoved(Closure $store): void
    {
        $infos = $store();
        $salon = InfoKey::of('salon');

        self::assertNull($infos->find($salon));

        $infos->save($salon, Infos::complete());
        $infos->save(InfoKey::of('other'), Infos::empty());
        self::assertEquals(Infos::complete(), $infos->find($salon));

        $infos->save($salon, Infos::complete()->withWheelchair(Level::No));
        self::assertSame(Level::No, $infos->find($salon)?->wheelchair);

        $infos->remove($salon);
        self::assertNull($infos->find($salon));
        self::assertEquals(Infos::empty(), $infos->find(InfoKey::of('other')));
    }

    /**
     * @param Closure(): AccessNeedsStore $store
     */
    #[DataProvider('needsStores')]
    public function testTheSealedNeedsArePutReplacedAndRemoved(Closure $store): void
    {
        $needs = $store();
        $salon = InfoKey::of('salon');

        self::assertNull($needs->get($salon, 'ada'));
        self::assertSame([], $needs->all($salon));

        $needs->put($salon, 'zoe', 'sealed-zoe');
        $needs->put($salon, 'ada', 'sealed-ada');
        $needs->put($salon, '10', 'sealed-10');
        $needs->put($salon, '9', 'sealed-9');
        $needs->put(InfoKey::of('other'), 'ada', 'sealed-other');
        $needs->put($salon, 'ada', 'sealed-ada-2');

        self::assertSame('sealed-ada-2', $needs->get($salon, 'ada'));
        self::assertSame(['10', '9', 'ada', 'zoe'], array_map(strval(...), array_keys($needs->all($salon))));
        self::assertSame(['sealed-10', 'sealed-9', 'sealed-ada-2', 'sealed-zoe'], array_values($needs->all($salon)));

        self::assertSame(['other' => 'sealed-other', 'salon' => 'sealed-ada-2'], $needs->ofParticipant('ada'));
        self::assertSame(['salon' => 'sealed-9'], $needs->ofParticipant('9'));
        self::assertSame([], $needs->ofParticipant('grace'));

        $needs->remove($salon, 'ada');
        self::assertNull($needs->get($salon, 'ada'));
        self::assertSame('sealed-other', $needs->get(InfoKey::of('other'), 'ada'));
    }

    public function testTheTablesAreAddedOnce(): void
    {
        $schema = AccessibilityInfoTables::configure(Schema::editor()->create());

        self::assertTrue($schema->hasTable(AccessibilityInfoTables::INFOS));
        self::assertTrue($schema->hasTable(AccessibilityInfoTables::ACCESS_NEEDS));
        self::assertSame(191, $schema->getTable(AccessibilityInfoTables::ACCESS_NEEDS)->getColumn('participant')->getLength());
        self::assertSame(64, $schema->getTable(AccessibilityInfoTables::INFOS)->getColumn('info_key')->getLength());
        self::assertSame(64, $schema->getTable(AccessibilityInfoTables::ACCESS_NEEDS)->getColumn('info_key')->getLength());
        self::assertEquals($schema, AccessibilityInfoTables::configure($schema));
    }

    private static function connection(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (AccessibilityInfoTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }

        return $connection;
    }

    public function testACollationThatIgnoresTheCaseNeverMixesTwoParticipants(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE '.AccessibilityInfoTables::ACCESS_NEEDS.' (info_key TEXT, participant TEXT COLLATE NOCASE, sealed TEXT)');

        $needs = new DbalAccessNeedsStore($connection);
        $needs->put(InfoKey::of('salon'), 'Ann', 'sealed-Ann');
        $needs->put(InfoKey::of('gala'), 'ann', 'sealed-ann');

        self::assertSame(['gala' => 'sealed-ann'], $needs->ofParticipant('ann'));
    }

    /**
     * SQLite's `RTRIM` collation ignores the spaces that end a text, as MySQL's `utf8mb4_bin` does.
     */
    public function testAFinalSpaceNeverMixesTwoParticipants(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE '.AccessibilityInfoTables::ACCESS_NEEDS.' (info_key TEXT, participant TEXT COLLATE RTRIM, sealed TEXT, PRIMARY KEY (info_key, participant))');

        $needs = new DbalAccessNeedsStore($connection);
        $salon = InfoKey::of('salon');
        $needs->put($salon, 'ann', 'sealed-ann');

        self::assertNull($needs->get($salon, 'ann '));
        $needs->remove($salon, 'ann ');

        try {
            $needs->put($salon, 'ann ', 'sealed-other');
            self::fail('The needs of another participant are never replaced.');
        } catch (UniqueConstraintViolationException) {
            self::assertSame('sealed-ann', $needs->get($salon, 'ann'));
        }
    }
}
