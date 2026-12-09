<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\CommerceQuickOrderBundle\Domain\Contract\ShoppingListRepository;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\DbalShoppingLists;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\QuickOrderTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(DbalShoppingLists::class)]
#[CoversClass(QuickOrderTables::class)]
final class DbalShoppingListsTest extends ShoppingListRepositoryContract
{
    private const string ID = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = self::connection();
    }

    public function testTheLinesAreWrittenAsAJsonObject(): void
    {
        $list = ShoppingList::stored(self::ID, 'account-1', 'Empty', [], new DateTimeImmutable('2026-12-08T12:00:00-05:00'), new DateTimeImmutable('2026-12-08T12:00:00Z'), 0);
        $this->lists()->save($list);
        $copy = ShoppingList::stored(str_repeat('b', 32), 'account-1', 'Lines', ['product:a/b' => 2], new DateTimeImmutable('2026-12-08T12:00:00Z'), new DateTimeImmutable('2026-12-08T12:00:00Z'), 0);
        $this->lists()->save($copy);

        self::assertSame('{}', $this->connection->fetchOne('SELECT items FROM '.QuickOrderTables::LISTS.' WHERE id = ?', [self::ID]));
        self::assertSame('{"product:a/b":2}', $this->connection->fetchOne('SELECT items FROM '.QuickOrderTables::LISTS.' WHERE id = ?', [str_repeat('b', 32)]));
        self::assertSame('2026-12-08T17:00:00.000000Z', $this->connection->fetchOne('SELECT created_at FROM '.QuickOrderTables::LISTS.' WHERE id = ?', [self::ID]));
    }

    public function testANewListUnderAnIdentifierAlreadyStoredIsRefused(): void
    {
        $at = new DateTimeImmutable('2026-12-08T12:00:00Z');
        $this->lists()->save(ShoppingList::stored(self::ID, 'account-1', 'First', [], $at, $at, 0));

        $this->expectException(QuickOrderRefused::class);
        $this->expectExceptionMessageIs(\sprintf('The shopping list %s was changed meanwhile: read it again.', self::ID));

        $this->lists()->save(ShoppingList::stored(self::ID, 'account-1', 'Second', [], $at, $at, 0));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function brokenRows(): iterable
    {
        yield 'a date in another form' => [['created_at' => '2026-12-08 12:00:00'], '"2026-12-08 12:00:00" in the column created_at is not a date.'];
        yield 'lines that are not JSON' => [['items' => '{'], 'The column items is not JSON.'];
        yield 'lines too deep' => [['items' => '{"product:a":[1]}'], 'The column items is not JSON.'];
        yield 'lines that are a number' => [['items' => '3'], 'The column items is not a JSON object.'];
        yield 'a quantity in text' => [['items' => '{"product:a":"2"}'], 'The column items holds units by reference.'];
        yield 'a list of quantities' => [['items' => '[2]'], 'The column items holds units by reference.'];
        yield 'a version in words' => [['version' => 'one'], 'The column version is not a number.'];
    }

    /**
     * @param array<string, mixed> $broken
     */
    #[DataProvider('brokenRows')]
    public function testARowTheTableHoldsInAnotherFormIsRefused(array $broken, string $message): void
    {
        $this->connection->insert(QuickOrderTables::LISTS, $broken + [
            'id' => self::ID,
            'owner' => 'account-1',
            'name' => 'December',
            'items' => '{}',
            'created_at' => '2026-12-08T12:00:00.000000Z',
            'changed_at' => '2026-12-08T12:00:00.000000Z',
            'version' => 1,
        ]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs($message);

        $this->lists()->find(self::ID);
    }

    public function testAColumnADriverGivesAsAnotherTypeIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs('The column name is not text.');

        $connection = self::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['id' => self::ID, 'owner' => 'account-1', 'name' => null]);

        new DbalShoppingLists($connection)->find(self::ID);
    }

    public function testNumbersADriverGivesAsTextAreRead(): void
    {
        $at = new DateTimeImmutable('2026-12-08T12:00:00Z');
        $connection = self::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['id' => self::ID, 'owner' => 'account-1', 'name' => 'December', 'items' => '{}', 'created_at' => '2026-12-08T12:00:00.000000Z', 'changed_at' => '2026-12-08T12:00:00.000000Z', 'version' => '3']);
        $connection->method('fetchOne')->willReturn('4');
        $connection->method('update')->willReturn('1');
        $lists = new DbalShoppingLists($connection);
        $list = ShoppingList::stored(self::ID, 'account-1', 'December', [], $at, $at, 3);

        $lists->save($list);

        self::assertSame(3, $lists->find(self::ID)?->version());
        self::assertSame(4, $lists->countOf('account-1'));
        self::assertSame(4, $list->version());
    }

    public function testACountTheDriverDoesNotGiveIsNone(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(false);

        self::assertSame(0, new DbalShoppingLists($connection)->countOf('account-1'));
    }

    public function testTheTableIsAddedOnceAndBinaryOnMysql(): void
    {
        $schema = QuickOrderTables::configure(Schema::editor()->create(), new MySQLPlatform());
        $table = $schema->getTable(QuickOrderTables::LISTS);

        self::assertSame($schema, QuickOrderTables::configure($schema));
        self::assertSame('utf8mb4_bin', $table->getColumn('id')->getCollation());
        self::assertSame('utf8mb4_bin', $table->getColumn('owner')->getCollation());
        self::assertNull($table->getColumn('name')->getCollation());
        self::assertNull(QuickOrderTables::configure(Schema::editor()->create())->getTable(QuickOrderTables::LISTS)->getColumn('owner')->getCollation());
    }

    public function testTheLengthOfEveryColumn(): void
    {
        $columns = [];

        foreach (QuickOrderTables::configure(Schema::editor()->create())->getTable(QuickOrderTables::LISTS)->getColumns() as $column) {
            $columns[$column->getObjectName()->toString()] = [$column->getLength(), $column->getNotnull()];
        }

        self::assertSame([
            'id' => [32, true],
            'owner' => [255, true],
            'name' => [255, true],
            'items' => [null, true],
            'created_at' => [27, true],
            'changed_at' => [27, true],
            'version' => [null, true],
        ], $columns);
    }

    #[Override]
    protected function lists(): ShoppingListRepository
    {
        return new DbalShoppingLists($this->connection);
    }

    public static function connection(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $platform = $connection->getDatabasePlatform();

        foreach (QuickOrderTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
            $connection->executeStatement($sql);
        }

        return $connection;
    }
}
