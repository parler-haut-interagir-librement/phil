<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use InvalidArgumentException;
use Override;
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;
use Phil\TimelineBundle\Domain\Exception\InvalidDate;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Domain\ValueObject\Place;
use Phil\TimelineBundle\Integration\Doctrine\DbalEntryStore;
use Phil\TimelineBundle\Integration\Doctrine\Exception\StoredEntryUnreadable;
use Phil\TimelineBundle\Integration\Doctrine\TimelineTables;
use Phil\TimelineBundle\Tests\Unit\Infrastructure\EntryStoreContract;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DbalEntryStore::class)]
#[CoversClass(StoredEntryUnreadable::class)]
#[CoversClass(TimelineTables::class)]
final class DbalEntryStoreTest extends EntryStoreContract
{
    public function testTheTableTakesItsPrefix(): void
    {
        $connection = $this->connection('app_');
        $store = new DbalEntryStore($connection, 'app_');
        $store->save('career', new Entry('e1', 'E', FuzzyDate::parse('2001')));

        $count = $connection->fetchOne('SELECT COUNT(*) FROM app_entry');
        $key = $connection->fetchOne('SELECT sort_key FROM app_entry');
        self::assertIsNumeric($count);
        self::assertIsNumeric($key);
        self::assertSame(1, (int) $count);
        self::assertSame(FuzzyDate::parse('2001')->sortKey(), (int) $key);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function changedRows(): iterable
    {
        yield 'a date' => ['date', 'soon'];
        yield 'an end before the start' => ['end_date', '1900'];
        yield 'a title' => ['title', ''];
        yield 'an address' => ['url', 'javascript:x'];
        yield 'a place label' => ['place_label', ' '];
        yield 'a latitude alone' => ['longitude', null];
    }

    #[DataProvider('changedRows')]
    public function testARowChangedByHandIsRefused(string $column, mixed $value): void
    {
        $connection = $this->connection();
        $store = new DbalEntryStore($connection);
        $store->save('career', new Entry('e1', 'E', FuzzyDate::parse('2001'), place: new Place('p', 'P', 1.0, 2.0)));

        $connection->update(TimelineTables::entries(), [$column => $value], ['id' => 'e1']);

        try {
            $store->find('career', 'e1');
            self::fail('The row is refused.');
        } catch (StoredEntryUnreadable $storedEntryUnreadable) {
            self::assertSame('The entry "e1" of the timeline "career" in the table phil_timeline_entry holds a value the bundle does not write.', $storedEntryUnreadable->getMessage());
            self::assertNotNull($storedEntryUnreadable->getPrevious());
        }
    }

    public function testARowWithoutAStringIdentifierIsReadAsEmpty(): void
    {
        $connection = $this->connection();
        $connection->insert(TimelineTables::entries(), ['timeline' => 'career', 'id' => '5', 'title' => 'T', 'date' => 'x', 'sort_key' => 0]);

        try {
            new DbalEntryStore($connection)->entries('career', 1);
            self::fail('The row is refused.');
        } catch (StoredEntryUnreadable $storedEntryUnreadable) {
            self::assertStringContainsString('The entry "5"', $storedEntryUnreadable->getMessage());
            self::assertInstanceOf(InvalidDate::class, $storedEntryUnreadable->getPrevious());
        }
    }

    public function testAWrongPrefixIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A table prefix is a lowercase letter');

        new DbalEntryStore($this->connection(), 'App');
    }

    public function testTheTableIsAddedOnce(): void
    {
        $schema = TimelineTables::configure($this->emptySchema());
        $again = TimelineTables::configure($schema);

        self::assertSame($schema, $again);
        self::assertTrue($schema->hasTable('phil_timeline_entry'));
        self::assertSame('phil_timeline_entry', TimelineTables::entries());
        self::assertSame(str_repeat('a', 40).'entry', TimelineTables::entries(str_repeat('a', 40)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongPrefixes(): iterable
    {
        yield 'uppercase' => ['App_'];
        yield 'a digit first' => ['1_'];
        yield 'too long' => [str_repeat('a', 41)];
        yield 'a newline after' => ["app_\n"];
        yield 'empty' => [''];
    }

    #[DataProvider('wrongPrefixes')]
    public function testAPrefixKeepsItsRule(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);

        TimelineTables::entries($prefix);
    }

    #[Override]
    protected function store(): EntryStoreInterface
    {
        return new DbalEntryStore($this->connection());
    }

    private function emptySchema(): Schema
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->createSchemaManager()->introspectSchema();
    }

    private function connection(string $prefix = TimelineTables::DEFAULT_PREFIX): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (TimelineTables::configure($this->emptySchema(), $prefix, $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        return $connection;
    }
}
