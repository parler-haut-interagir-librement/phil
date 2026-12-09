<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\CouponsBundle\Infrastructure\Doctrine\CouponSchemaListener;
use Phil\CouponsBundle\Infrastructure\Doctrine\CouponTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CouponSchemaListener::class)]
final class CouponSchemaListenerTest extends TestCase
{
    public function testTheTablesAreAddedToTheSchemaOfTheirConnectionOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new CouponSchemaListener($connection);

        $event = new GenerateSchemaEventArgs($this->manager($connection), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable(CouponTables::CODES));
        self::assertTrue($event->getSchema()->hasTable(CouponTables::OFFERS));
        self::assertTrue($event->getSchema()->hasTable(CouponTables::REDEMPTIONS));

        $event = new GenerateSchemaEventArgs($this->manager($other), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertFalse($event->getSchema()->hasTable(CouponTables::CODES));
    }

    private function manager(Connection $connection): EntityManagerInterface
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return $manager;
    }
}
