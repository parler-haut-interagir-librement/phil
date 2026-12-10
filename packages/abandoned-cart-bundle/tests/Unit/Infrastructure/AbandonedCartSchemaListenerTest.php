<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\AbandonedCartSchemaListener;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\AbandonedCartTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AbandonedCartSchemaListener::class)]
#[CoversClass(AbandonedCartTables::class)]
final class AbandonedCartSchemaListenerTest extends TestCase
{
    public function testTheTablesAreAddedToTheSchemaOfTheirConnectionOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new AbandonedCartSchemaListener($connection);

        $event = new GenerateSchemaEventArgs($this->manager($connection), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable(AbandonedCartTables::WATCHES));
        self::assertTrue($event->getSchema()->hasTable(AbandonedCartTables::CONSENTS));

        $event = new GenerateSchemaEventArgs($this->manager($other), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertFalse($event->getSchema()->hasTable(AbandonedCartTables::WATCHES));
    }

    public function testTheLengthAndNullabilityOfEveryColumn(): void
    {
        $schema = AbandonedCartTables::configure(Schema::editor()->create());
        $columns = [];

        foreach ([AbandonedCartTables::WATCHES, AbandonedCartTables::CONSENTS] as $table) {
            foreach ($schema->getTable($table)->getColumns() as $column) {
                $columns[$table.'.'.$column->getObjectName()->toString()] = [$column->getLength(), $column->getNotnull()];
            }
        }

        self::assertSame([
            'phil_abandoned_cart_watches.order_number' => [64, true],
            'phil_abandoned_cart_watches.address' => [254, true],
            'phil_abandoned_cart_watches.last_activity_at' => [27, true],
            'phil_abandoned_cart_watches.language' => [35, false],
            'phil_abandoned_cart_watches.reminded_at' => [27, false],
            'phil_abandoned_cart_watches.reopen_hash' => [64, false],
            'phil_abandoned_cart_watches.reopen_until' => [27, false],
            'phil_abandoned_cart_watches.unsubscribe_hash' => [64, false],
            'phil_abandoned_cart_watches.unsubscribe_until' => [27, false],
            'phil_abandoned_cart_watches.watch_end' => [32, false],
            'phil_abandoned_cart_watches.ended_at' => [27, false],
            'phil_abandoned_cart_consents.id' => [null, true],
            'phil_abandoned_cart_consents.address' => [254, true],
            'phil_abandoned_cart_consents.choice' => [9, true],
            'phil_abandoned_cart_consents.recorded_at' => [27, true],
            'phil_abandoned_cart_consents.source' => [32, true],
            'phil_abandoned_cart_consents.wording' => [null, true],
        ], $columns);
        self::assertTrue($schema->getTable(AbandonedCartTables::CONSENTS)->getColumn('id')->getAutoincrement());
    }

    private function manager(Connection $connection): EntityManagerInterface
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return $manager;
    }
}
