<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\AuditBundle\Domain\Chain\Anchor;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\RowKind;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\AuditBundle\Domain\Exception\ChainConflict;
use Phil\AuditBundle\Domain\Exception\UnreadableAnchors;
use Phil\AuditBundle\Infrastructure\Anchor\JsonLinesAnchorStore;
use Phil\AuditBundle\Infrastructure\Doctrine\AuditSchemaListener;
use Phil\AuditBundle\Infrastructure\Doctrine\AuditTable;
use Phil\AuditBundle\Infrastructure\Doctrine\DbalAuditRowRepository;
use Phil\AuditBundle\Infrastructure\Doctrine\DbalSegmentPurger;
use Phil\AuditBundle\Tests\Unit\Fixture\CutShortFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DbalAuditRowRepository::class)]
#[CoversClass(UnreadableAnchors::class)]
#[CoversClass(AuditTable::class)]
#[CoversClass(AuditSchemaListener::class)]
#[CoversClass(JsonLinesAnchorStore::class)]
#[CoversClass(DbalSegmentPurger::class)]
final class StorageTest extends TestCase
{
    public function testTheTableKeepsTheChain(): void
    {
        $connection = $this->connection();
        $repository = new DbalAuditRowRepository($connection);
        $first = AuditRow::append(null, 'orders', RowKind::Event, new DateTimeImmutable('2026-11-04 12:00:00.25 UTC'), 'v1', '{"a":1}');
        $second = AuditRow::append($first, 'orders', RowKind::Discontinuity, new DateTimeImmutable('2026-11-04 12:01 UTC'), 'v1', '{"b":2}');
        $member = AuditRow::append(null, 'members', RowKind::Event, new DateTimeImmutable('2026-11-04 12:02 UTC'), 'v1', '{}', Facts::of('member.joined', 'acct-7', Subject::of('member', 'm-1'), 'shop-a'));

        self::assertNull($repository->head('orders'));
        self::assertNull($repository->first('orders'));
        $repository->append($first);
        $repository->append($second);
        $repository->append($member);

        self::assertEquals($second, $repository->head('orders'));
        self::assertEquals($first, $repository->first('orders'));
        self::assertEquals($member, $repository->first('members'));
        self::assertEquals([$first, $second], iterator_to_array($repository->rows('orders'), false));
        self::assertSame(['members', 'orders'], $repository->segments());
        self::assertTrue($repository->head('orders')?->isIntact());
        self::assertTrue($repository->first('members')?->isIntact());
        self::assertEquals(Facts::none(), $repository->first('orders')?->facts);

        try {
            $repository->append(AuditRow::append($first, 'orders', RowKind::Event, new DateTimeImmutable(), 'v1', '{"c":3}'));
            self::fail('A place was taken twice.');
        } catch (ChainConflict $chainConflict) {
            self::assertSame('Row 2 of "orders" was appended by another process.', $chainConflict->getMessage());
        }
    }

    public function testAPurgeRemovesTheRowsUpToItsSequenceOnly(): void
    {
        $connection = $this->connection();
        $repository = new DbalAuditRowRepository($connection);
        $at = new DateTimeImmutable('2019-03-01 UTC');
        $first = AuditRow::append(null, 'orders', RowKind::Event, $at, 'v1', '{}');
        $second = AuditRow::append($first, 'orders', RowKind::Event, $at, 'v1', '{}');
        $third = AuditRow::append($second, 'orders', RowKind::Event, $at, 'v1', '{}');
        $member = AuditRow::append(null, 'members', RowKind::Event, $at, 'v1', '{}');

        foreach ([$first, $second, $third, $member] as $row) {
            $repository->append($row);
        }

        $purger = new DbalSegmentPurger($connection);
        self::assertSame(2, $purger->purge('orders', 2));
        self::assertEquals([$third], iterator_to_array($repository->rows('orders'), false));
        self::assertEquals([$member], iterator_to_array($repository->rows('members'), false));
        self::assertSame(0, $purger->purge('orders', 2));
        self::assertSame(1, $purger->purge('orders', 3));
        self::assertSame(['members'], $repository->segments());
    }

    public function testTheTableIsAddedToItsConnectionsSchema(): void
    {
        $schema = AuditTable::configure($this->emptySchema(), new MySQLPlatform());
        $table = $schema->getTable('phil_audit_row');

        self::assertSame(['segment', 'sequence', 'kind', 'recorded_at', 'serialization_version', 'payload', 'previous_hash', 'hash', 'action', 'actor', 'subject_type', 'subject_id', 'tenant', 'transaction_id'], array_map(static fn (Column $column): string => $column->getName(), $table->getColumns()));
        self::assertSame([64, 128, 64, 128, 255], array_map(static fn (string $column): ?int => $table->getColumn($column)->getLength(), ['action', 'actor', 'subject_type', 'subject_id', 'tenant']));
        self::assertSame([false, false, false, false, false], array_map(static fn (string $column): bool => $table->getColumn($column)->getNotnull(), ['action', 'actor', 'subject_type', 'subject_id', 'tenant']));
        self::assertTrue($table->getColumn('hash')->getNotnull());
        self::assertSame(
            [
                'phil_audit_row_recorded' => ['recorded_at', 'segment', 'sequence'],
                'phil_audit_row_actor' => ['actor', 'recorded_at', 'segment', 'sequence'],
                'phil_audit_row_action' => ['action', 'recorded_at', 'segment', 'sequence'],
                'phil_audit_row_subject' => ['subject_type', 'subject_id', 'recorded_at', 'segment', 'sequence'],
                'phil_audit_row_tenant' => ['tenant', 'recorded_at', 'segment', 'sequence'],
                'phil_audit_row_transaction' => ['transaction_id', 'recorded_at', 'segment', 'sequence'],
            ],
            array_map(static fn (Index $index): array => array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns()), array_filter($table->getIndexes(), static fn (string $name): bool => str_starts_with($name, 'phil_audit_row_'), \ARRAY_FILTER_USE_KEY)),
        );
        self::assertSame([64, 16, 27, 32, 64, 64], [$table->getColumn('segment')->getLength(), $table->getColumn('kind')->getLength(), $table->getColumn('recorded_at')->getLength(), $table->getColumn('serialization_version')->getLength(), $table->getColumn('previous_hash')->getLength(), $table->getColumn('hash')->getLength()]);
        self::assertSame([true, true, true], [$table->getColumn('recorded_at')->getFixed(), $table->getColumn('previous_hash')->getFixed(), $table->getColumn('hash')->getFixed()]);
        self::assertSame([false, false, false], [$table->getColumn('segment')->getFixed(), $table->getColumn('kind')->getFixed(), $table->getColumn('serialization_version')->getFixed()]);
        self::assertSame(['segment', 'sequence'], $table->getPrimaryKey()?->getColumns());
        self::assertSame($schema, AuditTable::configure($schema, new MySQLPlatform()));

        $feed = $schema->getTable(AuditTable::FEED);
        self::assertSame([64, 64], [$feed->getColumn('feed')->getLength(), $feed->getColumn('segment')->getLength()]);
        self::assertSame('phil_audit_row', AuditTable::NAME);

        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([__DIR__]));
        $config->enableNativeLazyObjects(true);

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = new EntityManager($connection, $config);

        $event = new GenerateSchemaEventArgs($manager, $this->emptySchema());
        new AuditSchemaListener($connection)->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable('phil_audit_row'));

        $other = new GenerateSchemaEventArgs($manager, $this->emptySchema());
        new AuditSchemaListener($this->connection())->postGenerateSchema($other);
        self::assertFalse($other->getSchema()->hasTable('phil_audit_row'));
    }

    public function testTheTenantTheActorAndTheRecordCompareByteByByte(): void
    {
        $columns = ['actor', 'subject_id', 'tenant'];

        foreach ([[new MySQLPlatform(), 'utf8mb4_bin'], [new MariaDBPlatform(), 'utf8mb4_bin'], [new PostgreSQLPlatform(), 'C'], [new SQLitePlatform(), null]] as [$platform, $collation]) {
            $table = AuditTable::configure($this->emptySchema(), $platform)->getTable(AuditTable::NAME);

            self::assertSame([$collation, $collation, $collation], array_map(static fn (string $column): ?string => $table->getColumn($column)->getCollation(), $columns), $platform::class);
            self::assertSame([null, null, null, null], array_map(static fn (string $column): ?string => $table->getColumn($column)->getCollation(), ['segment', 'action', 'subject_type', 'payload']), 'The other columns keep the default one.');
            self::assertSame($collation, AuditTable::binaryCollation($platform));
        }

        self::assertStringContainsString('tenant VARCHAR(255) DEFAULT NULL COLLATE `utf8mb4_bin`', implode(';', AuditTable::configure($this->emptySchema(), new MySQLPlatform())->toSql(new MySQLPlatform())));
    }

    public function testTheDatabaseDerivesTheTransactionFromThePayload(): void
    {
        $member = "JSON_UNQUOTE(JSON_EXTRACT(payload, '$.transaction_id'))";
        $mysql = \sprintf("VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin GENERATED ALWAYS AS (CASE WHEN JSON_VALID(payload) THEN CASE WHEN JSON_TYPE(JSON_EXTRACT(payload, '$.transaction_id')) = 'STRING' AND CHAR_LENGTH(%1\$s) <= 64 THEN %1\$s END END) VIRTUAL", $member);
        $postgresql = "VARCHAR(64) COLLATE \"C\" GENERATED ALWAYS AS (CASE WHEN payload IS JSON OBJECT AND payload !~ '\\\\u0000|\\\\u[dD][89abAB][0-9a-fA-F]{2}(?!\\\\u[dD][c-fC-F])|(?<!\\\\u[dD][89abAB][0-9a-fA-F]{2})\\\\u[dD][c-fC-F]' THEN CASE WHEN (payload::json -> 'transaction_id')::text ~ '^\"[A-Za-z0-9._:-]{1,64}\"$' THEN payload::json ->> 'transaction_id' END END) STORED";

        foreach ([[new MySQLPlatform(), $mysql, 'utf8mb4_bin'], [new MariaDBPlatform(), $mysql, 'utf8mb4_bin'], [new PostgreSQLPlatform(), $postgresql, 'C']] as [$platform, $definition, $collation]) {
            self::assertSame($definition, AuditTable::transactionDefinition($platform), $platform::class);
            $column = AuditTable::configure($this->emptySchema(), $platform)->getTable(AuditTable::NAME)->getColumn(AuditTable::TRANSACTION);
            self::assertSame([$definition, 64, false, $collation], [$column->getColumnDefinition(), $column->getLength(), $column->getNotnull(), $column->getCollation()], 'What the schema reads back, the generation aside.');
        }

        self::assertSame("CASE WHEN json_valid(payload) THEN CASE WHEN json_type(payload, '$.transaction_id') = 'text' AND length(json_extract(payload, '$.transaction_id')) <= 64 THEN json_extract(payload, '$.transaction_id') END END", AuditTable::transactionExpression(new SQLitePlatform()));

        foreach ([new SQLitePlatform(), new OraclePlatform()] as $platform) {
            self::assertNull(AuditTable::transactionDefinition($platform));
            $table = AuditTable::configure($this->emptySchema(), $platform)->getTable(AuditTable::NAME);
            self::assertFalse($table->hasColumn(AuditTable::TRANSACTION), $platform::class);
            self::assertFalse($table->hasIndex('phil_audit_row_transaction'));
        }

        self::assertNull(AuditTable::transactionExpression(new OraclePlatform()));
        self::assertSame('transaction_id', AuditTable::TRANSACTION);
    }

    public function testAnchorsAreAppendedAndReadBack(): void
    {
        $file = $this->anchorFile();
        $store = new JsonLinesAnchorStore($file);
        $at = new DateTimeImmutable('2026-11-04T23:59:00+00:00');

        self::assertSame([], $store->anchors('orders'));
        $store->write('orders', $at, str_repeat('a', 64), str_repeat('b', 64));
        $store->write('members', $at, str_repeat('c', 64), str_repeat('d', 64));
        $store->write('orders', $at->modify('+1 day'), str_repeat('a', 64), str_repeat('e', 64));
        file_put_contents($file, "\n", \FILE_APPEND);

        self::assertEquals([new Anchor('orders', $at, str_repeat('a', 64), str_repeat('b', 64)), new Anchor('orders', $at->modify('+1 day'), str_repeat('a', 64), str_repeat('e', 64))], $store->anchors('orders'));
        self::assertCount(1, $store->anchors('members'));
        self::assertStringStartsWith('{"segment":"orders","period_end":"2026-11-04T23:59:00+00:00","first_hash":"'.str_repeat('a', 64).'","head_hash":"'.str_repeat('b', 64)."\"}\n", (string) file_get_contents($file));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('The anchor of "orders" could not be written to /nonexistent/directory/anchors.jsonl.');
        new JsonLinesAnchorStore('/nonexistent/directory/anchors.jsonl')->write('orders', $at, 'a', 'b');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function damagedLines(): iterable
    {
        $anchor = ['segment' => 'orders', 'period_end' => '2026-11-06T00:00:00+00:00', 'first_hash' => 'a', 'head_hash' => 'b'];

        yield 'not json' => ['not json'];
        yield 'a text' => ['"orders"'];
        yield 'a line cut short' => [substr(json_encode($anchor, \JSON_THROW_ON_ERROR), 0, -5)];

        foreach (array_keys($anchor) as $field) {
            yield 'without '.$field => [json_encode(array_diff_key($anchor, [$field => true]), \JSON_THROW_ON_ERROR)];
            yield $field.' not a text' => [json_encode([$field => 5] + $anchor, \JSON_THROW_ON_ERROR)];
        }

        yield 'a date that does not read' => [json_encode(['period_end' => 'yesterday'] + $anchor, \JSON_THROW_ON_ERROR)];
        yield 'a date that does not exist' => [json_encode(['period_end' => '2026-02-30T00:00:00+00:00'] + $anchor, \JSON_THROW_ON_ERROR)];
    }

    /**
     * The line is named, its content never shown, and it fails the reading of every segment: which one it was an
     * anchor of can no longer be told.
     */
    #[DataProvider('damagedLines')]
    public function testADamagedAnchorIsNamed(string $line): void
    {
        $file = $this->anchorFile();
        $store = new JsonLinesAnchorStore($file);
        $store->write('orders', new DateTimeImmutable('2026-11-04T23:59:00+00:00'), 'a', 'b');
        file_put_contents($file, "\n".$line, \FILE_APPEND);

        foreach (['orders', 'members'] as $segment) {
            try {
                $store->anchors($segment);
                self::fail('A damaged anchor must not pass unseen.');
            } catch (UnreadableAnchors $unreadableAnchors) {
                self::assertSame(\sprintf('Line 3 of %s is not an anchor: the file was damaged or changed.', $file), $unreadableAnchors->getMessage());
            }
        }
    }

    public function testALastAnchorWithoutItsLineEndIsRead(): void
    {
        $file = $this->anchorFile();
        $store = new JsonLinesAnchorStore($file);
        $store->write('orders', new DateTimeImmutable('2026-11-04T23:59:00+00:00'), 'a', 'b');
        file_put_contents($file, trim((string) file_get_contents($file)));

        self::assertCount(1, $store->anchors('orders'));
    }

    public function testAnchorsThatCannotBeReadAreNotAbsent(): void
    {
        $directory = $this->anchorFile();
        mkdir($directory);
        symlink($directory.'/gone', $directory.'/link');
        CutShortFile::$content = '{"segment":"orders","period_end":"2026-11-04T23:59:00+00:00","first_hash":"a","head_hash":"b"}'."\n";
        stream_wrapper_register('cut-short', CutShortFile::class);
        $files = ['a storage not mounted' => $directory.'/absent/anchors.jsonl', 'a directory' => $directory, 'a link to nothing' => $directory.'/link', 'a read the disk fails' => 'cut-short://anchors'];

        if (0 !== posix_getuid()) {
            touch($directory.'/closed');
            chmod($directory.'/closed', 0);
            $files['a file of another user'] = $directory.'/closed';
            mkdir($directory.'/shut');
            touch($directory.'/shut/anchors.jsonl');
            chmod($directory.'/shut', 0);
            $files['a directory of another user'] = $directory.'/shut/anchors.jsonl';
        }

        try {
            foreach ($files as $case => $file) {
                try {
                    new JsonLinesAnchorStore($file)->anchors('orders');
                    self::fail($case);
                } catch (UnreadableAnchors $unreadableAnchors) {
                    self::assertSame(\sprintf('The anchors of %s cannot be read.', $file), $unreadableAnchors->getMessage());
                }
            }
        } finally {
            stream_wrapper_unregister('cut-short');
            @chmod($directory.'/shut', 0o700);
        }
    }

    private function anchorFile(): string
    {
        return sys_get_temp_dir().'/phil-audit-'.bin2hex(random_bytes(4)).'.jsonl';
    }

    private function emptySchema(): Schema
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->createSchemaManager()->introspectSchema();
    }

    private function connection(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (AuditTable::configure($this->emptySchema(), $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        return $connection;
    }
}
