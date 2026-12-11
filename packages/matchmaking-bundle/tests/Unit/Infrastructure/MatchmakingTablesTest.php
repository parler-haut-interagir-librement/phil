<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use InvalidArgumentException;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(MatchmakingTables::class)]
final class MatchmakingTablesTest extends TestCase
{
    public function testTheTablesAreNamedUnderThePrefix(): void
    {
        self::assertSame('phil_matchmaking_listing', MatchmakingTables::listings());
        self::assertSame('phil_matchmaking_response', MatchmakingTables::responses());
        self::assertSame('phil_matchmaking_response_record', MatchmakingTables::records());
        self::assertSame('phil_matchmaking_contact_exchange', MatchmakingTables::exchanges());
        self::assertSame('a_listing', MatchmakingTables::listings('a_'));
        self::assertSame('a_response', MatchmakingTables::responses('a_'));
        self::assertSame('a_response_record', MatchmakingTables::records('a_'));
        self::assertSame('a_contact_exchange', MatchmakingTables::exchanges('a_'));
        self::assertSame('a'.str_repeat('b', 39).'listing', MatchmakingTables::listings('a'.str_repeat('b', 39)));
    }

    #[TestWith([''])]
    #[TestWith(['_phil'])]
    #[TestWith(['9phil'])]
    #[TestWith(['Phil_'])]
    #[TestWith(['phil-'])]
    #[TestWith(["phil_\n"])]
    #[TestWith(['abcdefghijabcdefghijabcdefghijabcdefghijx'])]
    public function testAPrefixIsALowercaseLetterThenUpToThirtyNineMore(string $prefix): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".'));

        MatchmakingTables::configure(Schema::editor()->create(), $prefix);
    }

    public function testTheTablesHoldTheirColumnsAndIndexes(): void
    {
        $schema = MatchmakingTables::configure(Schema::editor()->create());

        $listings = $schema->getTable('phil_matchmaking_listing');
        self::assertSame(['kind', 'status', 'area_key', 'published_at'], $this->columns($listings, 'phil_matchmaking_listing_visible'));
        self::assertSame(['kind', 'status', 'expires_at'], $this->columns($listings, 'phil_matchmaking_listing_expiry'));
        self::assertSame(360, $listings->getColumn('area_key')->getLength());
        self::assertSame(120, $listings->getColumn('area')->getLength());
        self::assertSame(255, $listings->getColumn('exact')->getLength());
        self::assertSame(120, $listings->getColumn('title')->getLength());
        self::assertFalse($listings->getColumn('area')->getNotnull());
        self::assertFalse($listings->getColumn('acceptance')->getNotnull());
        self::assertFalse($listings->getColumn('minimum_age')->getNotnull());
        self::assertTrue($listings->getColumn('extensions')->getNotnull());
        self::assertTrue($listings->getColumn('created_at')->getNotnull());
        foreach (['area', 'area_key', 'exact', 'minimum_age', 'published_at', 'expires_at', 'reminded_at', 'moderation_reason', 'acceptance'] as $nullable) {
            self::assertFalse($listings->getColumn($nullable)->getNotnull(), $nullable);
        }

        foreach (['id', 'kind', 'author', 'title', 'criteria', 'status', 'created_at', 'extensions', 'reporters'] as $required) {
            self::assertTrue($listings->getColumn($required)->getNotnull(), $required);
        }

        $responses = $schema->getTable('phil_matchmaking_response');
        self::assertFalse($responses->getColumn('decided_at')->getNotnull());
        self::assertTrue($responses->getColumn('sent_at')->getNotnull());
        self::assertSame(['listing', 'respondent', 'status'], $this->columns($responses, 'phil_matchmaking_response_open'));

        $records = $schema->getTable('phil_matchmaking_response_record');

        foreach (['answer_by', 'decided_at', 'decline_reason', 'attendance'] as $nullable) {
            self::assertFalse($records->getColumn($nullable)->getNotnull(), $nullable);
        }

        self::assertTrue($records->getColumn('sent_at')->getNotnull());
        self::assertSame(['status', 'answer_by'], $this->columns($records, 'phil_matchmaking_response_record_overdue'));
        self::assertSame(['author', 'decided_at'], $this->columns($records, 'phil_matchmaking_response_record_decisions'));

        $exchanges = $schema->getTable('phil_matchmaking_contact_exchange');
        self::assertSame(IndexType::UNIQUE, $exchanges->getIndex('phil_matchmaking_contact_exchange_pair')->getType());
        self::assertSame(IndexType::REGULAR, $exchanges->getIndex('phil_matchmaking_contact_exchange_offerer')->getType());
        self::assertSame(['scanner'], $this->columns($exchanges, 'phil_matchmaking_contact_exchange_scanner'));
        self::assertSame(129, $exchanges->getColumn('pair')->getLength());
        self::assertSame(500, $exchanges->getColumn('offerer_note')->getLength());
        self::assertFalse($exchanges->getColumn('scanner_note')->getNotnull());
        self::assertFalse($exchanges->getColumn('offerer_note')->getNotnull());
        self::assertTrue($exchanges->getColumn('exchanged_at')->getNotnull());
    }

    public function testOnMySqlTheKeysCompareByteByByte(): void
    {
        $sql = implode("\n", MatchmakingTables::configure(Schema::editor()->create(), 'p_', new MySQLPlatform())->toSql(new MySQLPlatform()));

        self::assertStringContainsString('id VARCHAR(64) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_bin`', $sql);
        self::assertSame(4, substr_count($sql, 'PRIMARY KEY (id)'));
        self::assertStringContainsString('area_key VARCHAR(360) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_bin`', $sql);
        self::assertStringContainsString('pair VARCHAR(129) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_bin`', $sql);
        self::assertStringNotContainsString('title VARCHAR(120) CHARACTER SET', $sql);
        self::assertStringNotContainsString('offerer_note VARCHAR(500) CHARACTER SET', $sql);
    }

    public function testElsewhereTheKeysKeepTheDefaultCollation(): void
    {
        $sql = implode("\n", MatchmakingTables::configure(Schema::editor()->create(), 'p_', new PostgreSQLPlatform())->toSql(new PostgreSQLPlatform()));

        self::assertStringNotContainsString('utf8mb4', $sql);
        self::assertStringNotContainsString('utf8mb4', implode("\n", MatchmakingTables::configure(Schema::editor()->create(), 'p_')->toSql(new MySQLPlatform())));
    }

    public function testATableAlreadyThereIsLeftAsItIs(): void
    {
        $schema = MatchmakingTables::configure(Schema::editor()->create(), 'p_');

        self::assertEquals($schema, MatchmakingTables::configure($schema, 'p_'));
        self::assertCount(8, MatchmakingTables::configure($schema, 'q_')->getTables());
    }

    /**
     * @return list<string>
     */
    private function columns(Table $table, string $index): array
    {
        return array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $table->getIndex($index)->getIndexedColumns());
    }
}
