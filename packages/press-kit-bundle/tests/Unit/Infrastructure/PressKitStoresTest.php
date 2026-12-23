<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Schema;
use InvalidArgumentException;
use Phil\PressKitBundle\Domain\Contract\PressKitStore;
use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Infrastructure\Doctrine\DbalPressKitStore;
use Phil\PressKitBundle\Infrastructure\Doctrine\PressKitTables;
use Phil\PressKitBundle\Infrastructure\Memory\InMemoryPressKitStore;
use Phil\PressKitBundle\Tests\Unit\Fixture\Kits;
use Phil\PressKitBundle\Tests\Unit\Fixture\RecordingConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalPressKitStore::class)]
#[CoversClass(InMemoryPressKitStore::class)]
final class PressKitStoresTest extends TestCase
{
    /**
     * @return iterable<string, array{callable(): PressKitStore}>
     */
    public static function stores(): iterable
    {
        yield 'memory' => [static fn (): PressKitStore => new InMemoryPressKitStore()];
        yield 'doctrine' => [static fn (): PressKitStore => new DbalPressKitStore(self::connection())];
        yield 'doctrine with a prefix' => [static fn (): PressKitStore => new DbalPressKitStore(self::connection('app_'), 'app_')];
    }

    /**
     * @param callable(): PressKitStore $store
     */
    #[DataProvider('stores')]
    public function testAKitIsKeptReplacedAndRemoved(callable $store): void
    {
        $store = $store();
        self::assertNull($store->find('lantern'));
        self::assertSame([], $store->all());

        $store->save(Kits::full(published: false));
        $store->save(Kits::bare('a-first'));
        self::assertEquals(Kits::full(published: false), $store->find('lantern'));
        self::assertNull($store->find('Lantern'));

        $store->save(Kits::full());
        self::assertTrue($store->find('lantern')?->published);
        self::assertSame(['a-first', 'lantern'], array_map(static fn (PressKit $kit): string => $kit->key, $store->all()));
        self::assertEquals(Kits::full(), $store->all()[1]);

        $store->remove('lantern');
        self::assertNull($store->find('lantern'));
        self::assertSame(['a-first'], array_map(static fn (PressKit $kit): string => $kit->key, $store->all()));
        $store->remove('nothing');
    }

    public function testTheMemoryStoreSortsItsKeysAsText(): void
    {
        $store = new InMemoryPressKitStore(Kits::bare('10'), Kits::bare('9'), Kits::bare('b'));

        self::assertSame(['10', '9', 'b'], array_map(static fn (PressKit $kit): string => $kit->key, $store->all()));
    }

    public function testTheDoctrineStoreWritesTheKitInJsonWithItsPublication(): void
    {
        $connection = self::connection();
        new DbalPressKitStore($connection)->save(Kits::full());

        $row = $connection->fetchAssociative('SELECT kit_key, published, document FROM phil_press_kit_kit');
        self::assertIsArray($row);
        self::assertSame('lantern', $row['kit_key']);
        self::assertEquals(1, $row['published']);
        self::assertIsString($row['document']);
        self::assertStringContainsString('"description":"A game of lights.\nPlayed at night."', $row['document']);
        self::assertStringContainsString('"url":"https://example.com/review"', $row['document']);
        self::assertStringContainsString('"dateline":"Montréal"', $row['document']);
        self::assertSame(Kits::full()->toArray(), json_decode($row['document'], true));
    }

    public function testTheDoctrineStoreRefusesARowItDidNotWrite(): void
    {
        $connection = self::connection();
        $connection->insert('phil_press_kit_kit', ['kit_key' => 'bad', 'published' => 1, 'document' => '[1']);

        $this->expectExceptionObject(InvalidPressKit::because('A stored press kit is not a JSON object.'));

        new DbalPressKitStore($connection)->find('bad');
    }

    public function testTheDoctrineStoreRefusesADocumentTooDeep(): void
    {
        $connection = self::connection();
        $connection->insert('phil_press_kit_kit', ['kit_key' => 'deep', 'published' => 1, 'document' => '{"a":[[[[[[[[1]]]]]]]]}']);

        $this->expectExceptionObject(InvalidPressKit::because('A stored press kit is not a JSON object.'));

        new DbalPressKitStore($connection)->all();
    }

    public function testTheDoctrineStoreReadsADocumentOfEightLevels(): void
    {
        $connection = self::connection();
        $connection->insert('phil_press_kit_kit', ['kit_key' => 'deep', 'published' => 1, 'document' => '{"key":"deep","name":"n","published":true,"x":[[[[[[1]]]]]]}']);

        self::assertSame('deep', new DbalPressKitStore($connection)->find('deep')?->key);
    }

    public function testTheDoctrineStoreReadsADocumentOfNineLevelsNoMore(): void
    {
        $connection = self::connection();
        $connection->insert('phil_press_kit_kit', ['kit_key' => 'deep', 'published' => 1, 'document' => '{"key":"deep","name":"n","published":true,"x":[[[[[[[1]]]]]]]}']);

        $this->expectExceptionObject(InvalidPressKit::because('A stored press kit is not a JSON object.'));

        new DbalPressKitStore($connection)->find('deep');
    }

    public function testTheDoctrineStoreListsTheKitsByKey(): void
    {
        $store = new DbalPressKitStore(self::connection());
        $store->save(Kits::bare('b'));
        $store->save(Kits::bare('a'));
        $store->save(Kits::bare('c'));

        self::assertSame(['a', 'b', 'c'], array_map(static fn (PressKit $kit): string => $kit->key, $store->all()));
    }

    public function testTheDoctrineStoreBindsThePublicationAsABoolean(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => RecordingConnection::class]);
        self::assertInstanceOf(RecordingConnection::class, $connection);
        self::createTable($connection, PressKitTables::DEFAULT_PREFIX);

        new DbalPressKitStore($connection)->save(Kits::bare());

        self::assertSame([['published' => ParameterType::BOOLEAN]], $connection->insertTypes);
    }

    public function testTheDoctrineStoreRefusesABadPrefix(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DbalPressKitStore(self::connection(), 'Bad');
    }

    private static function connection(string $prefix = PressKitTables::DEFAULT_PREFIX): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        self::createTable($connection, $prefix);

        return $connection;
    }

    private static function createTable(Connection $connection, string $prefix): void
    {
        foreach (PressKitTables::configure(Schema::editor()->create(), $prefix)->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }
}
