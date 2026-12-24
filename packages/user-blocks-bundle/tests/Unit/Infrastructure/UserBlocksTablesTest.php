<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Schema;
use InvalidArgumentException;
use Phil\UserBlocks\Identifier;
use Phil\UserBlocksBundle\Application\Exception\StoredBlockUnreadable;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserBlocksTables::class)]
final class UserBlocksTablesTest extends TestCase
{
    public function testTheNamesOfTheTables(): void
    {
        self::assertSame('phil_user_blocks_restriction', UserBlocksTables::restrictions());
        self::assertSame('phil_user_blocks_filter', UserBlocksTables::filters());
        self::assertSame('club_restriction', UserBlocksTables::restrictions('club_'));
        self::assertSame('club_filter', UserBlocksTables::filters('club_'));
        self::assertSame(260, UserBlocksTables::TARGET_LENGTH);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongPrefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'a digit first' => ['1club_'];
        yield 'uppercase' => ['Club_'];
        yield 'a quote' => ["club'_"];
        yield 'too long' => ['a'.str_repeat('b', 40)];
        yield 'a line feed after it' => ["club_\n"];
    }

    #[DataProvider('wrongPrefixes')]
    public function testAWrongPrefixIsRefused(string $prefix): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".'));

        UserBlocksTables::restrictions($prefix);
    }

    public function testTheLongestPrefixKeepsEveryNameWithinTheLimitOfPostgreSql(): void
    {
        $prefix = 'a'.str_repeat('b', 39);
        $schema = UserBlocksTables::configure(Schema::editor()->create(), $prefix);

        foreach ($schema->getTables() as $table) {
            foreach ($table->getIndexes() as $index) {
                self::assertLessThanOrEqual(63, \strlen($index->getObjectName()->toString()));
            }
        }

        self::assertSame(51, \strlen(UserBlocksTables::restrictions($prefix)));
    }

    public function testTheTablesTheirColumnsAndTheirIndexes(): void
    {
        $schema = UserBlocksTables::configure(Schema::editor()->create(), 'app_');
        $restrictions = $schema->getTable('app_restriction');
        $filters = $schema->getTable('app_filter');

        self::assertSame(['id', 'owner', 'target', 'level', 'since', 'ends_at'], array_map(static fn (Column $column): string => $column->getObjectName()->toString(), $restrictions->getColumns()));
        self::assertSame(['id', 'owner', 'filter_id', 'definition', 'since', 'ends_at'], array_map(static fn (Column $column): string => $column->getObjectName()->toString(), $filters->getColumns()));
        self::assertTrue($restrictions->getColumn('id')->getAutoincrement());
        self::assertTrue($filters->getColumn('id')->getAutoincrement());
        self::assertSame(191, $restrictions->getColumn('owner')->getLength());
        self::assertSame(260, $restrictions->getColumn('target')->getLength());
        self::assertSame(16, $restrictions->getColumn('level')->getLength());
        self::assertSame(26, $filters->getColumn('filter_id')->getLength());
        self::assertTrue($restrictions->getColumn('since')->getNotnull());
        self::assertFalse($restrictions->getColumn('ends_at')->getNotnull());
        self::assertTrue($filters->getColumn('definition')->getNotnull());
        self::assertFalse($filters->getColumn('ends_at')->getNotnull());

        self::assertSame(IndexType::UNIQUE, $restrictions->getIndex('app_restriction_unique')->getType());
        self::assertSame(['owner', 'target'], $this->columns($restrictions->getIndex('app_restriction_unique')));
        self::assertSame(IndexType::REGULAR, $restrictions->getIndex('app_restriction_target')->getType());
        self::assertSame(['target'], $this->columns($restrictions->getIndex('app_restriction_target')));
        self::assertSame(IndexType::REGULAR, $restrictions->getIndex('app_restriction_ends_at')->getType());
        self::assertSame(['ends_at'], $this->columns($restrictions->getIndex('app_restriction_ends_at')));
        self::assertSame(IndexType::UNIQUE, $filters->getIndex('app_filter_unique')->getType());
        self::assertSame(['owner', 'filter_id'], $this->columns($filters->getIndex('app_filter_unique')));
        self::assertSame(['ends_at'], $this->columns($filters->getIndex('app_filter_ends_at')));
    }

    public function testTheKeysCompareByteByByteOnMySql(): void
    {
        $schema = UserBlocksTables::configure(Schema::editor()->create(), 'app_', new MySQLPlatform());
        $sql = implode("\n", $schema->toSql(new MySQLPlatform()));

        foreach ([['app_restriction', 'owner'], ['app_restriction', 'target'], ['app_filter', 'owner'], ['app_filter', 'filter_id']] as [$table, $column]) {
            self::assertSame('utf8mb4_bin', $schema->getTable($table)->getColumn($column)->getCollation(), $table.'.'.$column);
            self::assertSame('utf8mb4', $schema->getTable($table)->getColumn($column)->getCharset(), $table.'.'.$column);
        }

        self::assertNull($schema->getTable('app_restriction')->getColumn('level')->getCollation());
        self::assertStringContainsString('COLLATE `utf8mb4_bin`', $sql);
    }

    public function testTheKeysKeepTheDefaultCollationElsewhere(): void
    {
        $schema = UserBlocksTables::configure(Schema::editor()->create(), 'app_', new PostgreSQLPlatform());

        self::assertNull($schema->getTable('app_restriction')->getColumn('owner')->getCollation());
        self::assertNull($schema->getTable('app_filter')->getColumn('filter_id')->getCharset());
    }

    public function testTheTablesOfTheInstance(): void
    {
        $schema = UserBlocksTables::configure(Schema::editor()->create(), 'app_', new MySQLPlatform());
        $blocks = $schema->getTable('app_instance_block');
        $lifts = $schema->getTable('app_instance_lift');

        self::assertSame('app_instance_block', UserBlocksTables::instanceBlocks('app_'));
        self::assertSame('app_instance_lift', UserBlocksTables::instanceLifts('app_'));
        self::assertSame(['id', 'target', 'level', 'since'], array_map(static fn (Column $column): string => $column->getObjectName()->toString(), $blocks->getColumns()));
        self::assertSame(['id', 'member', 'target'], array_map(static fn (Column $column): string => $column->getObjectName()->toString(), $lifts->getColumns()));
        self::assertTrue($blocks->getColumn('id')->getAutoincrement());
        self::assertTrue($lifts->getColumn('id')->getAutoincrement());
        self::assertSame(UserBlocksTables::TARGET_LENGTH, $blocks->getColumn('target')->getLength());
        self::assertSame(16, $blocks->getColumn('level')->getLength());
        self::assertTrue($blocks->getColumn('since')->getNotnull());
        self::assertSame(Identifier::MAX_MEMBER_LENGTH, $lifts->getColumn('member')->getLength());
        self::assertSame(UserBlocksTables::TARGET_LENGTH, $lifts->getColumn('target')->getLength());
        self::assertSame('utf8mb4_bin', $blocks->getColumn('target')->getCollation());
        self::assertSame('utf8mb4_bin', $lifts->getColumn('member')->getCollation());
        self::assertSame('utf8mb4_bin', $lifts->getColumn('target')->getCollation());
        self::assertSame(IndexType::UNIQUE, $blocks->getIndex('app_instance_block_unique')->getType());
        self::assertSame(IndexType::UNIQUE, $lifts->getIndex('app_instance_lift_unique')->getType());
        self::assertSame(['member', 'target'], $this->columns($lifts->getIndex('app_instance_lift_unique')));
        self::assertSame(IndexType::REGULAR, $lifts->getIndex('app_instance_lift_target')->getType());
        self::assertSame(['target'], $this->columns($lifts->getIndex('app_instance_lift_target')));
        self::assertSame(['target'], $this->columns($blocks->getIndex('app_instance_block_unique')));
    }

    public function testATableAlreadyThereIsKept(): void
    {
        $schema = UserBlocksTables::configure(Schema::editor()->create(), 'app_');
        $again = UserBlocksTables::configure($schema, 'app_');

        self::assertCount(4, $again->getTables());
        self::assertCount(8, UserBlocksTables::configure($again, 'other_')->getTables());
    }

    public function testAnInstantIsWrittenInUtcToTheSecondAndReadBack(): void
    {
        $written = UserBlocksTables::write(new DateTimeImmutable('2026-06-01 08:30:15.75', new DateTimeZone('America/Toronto')));

        self::assertSame('2026-06-01 12:30:15', $written);
        self::assertSame('2026-06-01 12:30:15.000000 UTC', UserBlocksTables::read($written, 't', 'c')->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-06-01 12:30:15.000000 UTC', UserBlocksTables::read('2026-06-01 12:30:15.123456', 't', 'c')->format('Y-m-d H:i:s.u T'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unreadableInstants(): iterable
    {
        yield 'not text' => [1_717_200_000];
        yield 'null' => [null];
        yield 'not an instant' => ['yesterday'];
    }

    #[DataProvider('unreadableInstants')]
    public function testAnInstantTheBundleDidNotWriteIsRefused(mixed $value): void
    {
        $this->expectExceptionObject(StoredBlockUnreadable::column('app_restriction', 'since'));

        UserBlocksTables::read($value, 'app_restriction', 'since');
    }

    /**
     * @return list<string>
     */
    private function columns(Index $index): array
    {
        return array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
    }
}
