<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplaySchemaListener;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplayTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimezoneDisplayTables::class)]
#[CoversClass(TimezoneDisplaySchemaListener::class)]
final class SchemaTest extends TestCase
{
    public function testTheTableKeysTheAccountAndKeepsItsZoneAndItsRefusal(): void
    {
        $table = TimezoneDisplayTables::configure(Schema::editor()->create())->getTable(TimezoneDisplayTables::ACCOUNTS);

        self::assertSame(['account'], array_map(static fn (mixed $column): string => $column->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(191, $table->getColumn('account')->getLength());
        self::assertSame(64, $table->getColumn('time_zone')->getLength());
        self::assertFalse($table->getColumn('time_zone')->getNotnull());
        self::assertTrue($table->getColumn('declined')->getNotnull());
        self::assertFalse($table->getColumn('declined')->getDefault());
        self::assertNull($table->getColumn('account')->getCollation());
    }

    public function testMySqlComparesTheAccountsByteByByte(): void
    {
        $table = TimezoneDisplayTables::configure(Schema::editor()->create(), new MySQLPlatform())->getTable(TimezoneDisplayTables::ACCOUNTS);

        self::assertSame('utf8mb4_bin', $table->getColumn('account')->getCollation());
        self::assertSame('utf8mb4', $table->getColumn('account')->getCharset());
        self::assertNull($table->getColumn('time_zone')->getCollation());
        self::assertNull(TimezoneDisplayTables::configure(Schema::editor()->create(), new PostgreSQLPlatform())->getTable(TimezoneDisplayTables::ACCOUNTS)->getColumn('account')->getCollation());
    }

    public function testATableAlreadyThereIsKept(): void
    {
        $schema = TimezoneDisplayTables::configure(Schema::editor()->create());

        self::assertSame($schema, TimezoneDisplayTables::configure($schema));
    }

    public function testTheListenerAddsTheTableToItsOwnConnectionOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new TimezoneDisplaySchemaListener($connection);

        $mine = self::createStub(EntityManagerInterface::class);
        $mine->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($mine, Schema::editor()->create());
        $listener->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable(TimezoneDisplayTables::ACCOUNTS));

        $theirs = self::createStub(EntityManagerInterface::class);
        $theirs->method('getConnection')->willReturn($other);
        $event = new GenerateSchemaEventArgs($theirs, Schema::editor()->create());
        $listener->postGenerateSchema($event);

        self::assertFalse($event->getSchema()->hasTable(TimezoneDisplayTables::ACCOUNTS));
    }
}
