<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\PreordersBundle\Infrastructure\Doctrine\PreorderSchemaListener;
use Phil\PreordersBundle\Infrastructure\Doctrine\PreorderTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PreorderSchemaListener::class)]
#[CoversClass(PreorderTables::class)]
final class PreorderSchemaListenerTest extends TestCase
{
    public function testTheTablesAreAddedToTheSchemaOfTheirConnectionOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new PreorderSchemaListener($connection);

        $event = new GenerateSchemaEventArgs($this->manager($connection), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable(PreorderTables::RELEASES));
        self::assertTrue($event->getSchema()->hasTable(PreorderTables::PREORDERS));

        $event = new GenerateSchemaEventArgs($this->manager($other), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertFalse($event->getSchema()->hasTable(PreorderTables::RELEASES));
    }

    public function testTheTablesAreAddedOnceAndCompareByteByByteOnMySql(): void
    {
        $schema = PreorderTables::configure(Schema::editor()->create(), new MySQLPlatform());
        $again = PreorderTables::configure($schema, new MySQLPlatform());

        self::assertCount(2, $again->getTables());
        $key = $again->getTable(PreorderTables::PREORDERS)->getColumn('release_key');
        self::assertSame('utf8mb4_bin', $key->getCollation());
        self::assertSame('utf8mb4', $key->getCharset());
        self::assertNull(PreorderTables::configure(Schema::editor()->create())->getTable(PreorderTables::RELEASES)->getColumn('state')->getCollation());
        self::assertTrue($again->getTable(PreorderTables::RELEASES)->getColumn('state')->getNotnull());
        self::assertFalse($again->getTable(PreorderTables::RELEASES)->getColumn('locks_at')->getNotnull());
        self::assertSame(26, $again->getTable(PreorderTables::RELEASES)->getColumn('locks_at')->getLength());
    }

    public function testTheLengthOfEveryColumn(): void
    {
        $schema = PreorderTables::configure(Schema::editor()->create());
        $lengths = [];

        foreach ([PreorderTables::RELEASES, PreorderTables::PREORDERS] as $table) {
            foreach ($schema->getTable($table)->getColumns() as $column) {
                $lengths[$table.'.'.$column->getObjectName()->toString()] = $column->getLength();
            }
        }

        self::assertSame([
            PreorderTables::RELEASES.'.release_key' => 64,
            PreorderTables::RELEASES.'.expected_on' => 26,
            PreorderTables::RELEASES.'.locks_at' => 26,
            PreorderTables::RELEASES.'.state' => 16,
            PreorderTables::RELEASES.'.released_at' => 26,
            PreorderTables::PREORDERS.'.order_number' => 64,
            PreorderTables::PREORDERS.'.release_key' => 64,
            PreorderTables::PREORDERS.'.items' => null,
            PreorderTables::PREORDERS.'.placed_at' => 26,
            PreorderTables::PREORDERS.'.announced_total' => null,
            PreorderTables::PREORDERS.'.currency' => 3,
            PreorderTables::PREORDERS.'.state' => 16,
            PreorderTables::PREORDERS.'.noticed_at' => 26,
            PreorderTables::PREORDERS.'.closed_at' => 26,
            PreorderTables::PREORDERS.'.reminded_at' => 26,
            PreorderTables::PREORDERS.'.reminders_stopped' => null,
            PreorderTables::PREORDERS.'.notice_requested_at' => 26,
            PreorderTables::PREORDERS.'.cancellation_due_at' => 26,
            PreorderTables::PREORDERS.'.billing_due_at' => 26,
        ], $lengths);
        self::assertFalse($schema->getTable(PreorderTables::PREORDERS)->getColumn('notice_requested_at')->getNotnull());
        self::assertFalse($schema->getTable(PreorderTables::PREORDERS)->getColumn('cancellation_due_at')->getNotnull());
        self::assertFalse($schema->getTable(PreorderTables::PREORDERS)->getColumn('billing_due_at')->getNotnull());
        self::assertFalse($schema->getTable(PreorderTables::PREORDERS)->getColumn('reminders_stopped')->getDefault());
        self::assertTrue($schema->getTable(PreorderTables::PREORDERS)->getColumn('reminders_stopped')->getNotnull());
    }

    private function manager(Connection $connection): EntityManagerInterface
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return $manager;
    }
}
