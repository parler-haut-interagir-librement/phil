<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use Phil\DonationsBundle\Infrastructure\Doctrine\SchemaListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaListener::class)]
#[CoversClass(DonationTables::class)]
final class SchemaListenerTest extends TestCase
{
    public function testTheTablesAreAddedToTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());

        new SchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable(DonationTables::DONATION));
        self::assertTrue($event->getSchema()->hasTable(DonationTables::PLEDGE));
    }

    public function testTheTablesAreThoseOfThePlatform(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0']);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());

        new SchemaListener($connection)->postGenerateSchema($event);

        self::assertSame('utf8mb4_bin', $event->getSchema()->getTable(DonationTables::DONATION)->getColumn('id')->getCollation());
    }

    public function testAnotherConnectionIsLeftAlone(): void
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());

        new SchemaListener(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]))->postGenerateSchema($event);

        self::assertFalse($event->getSchema()->hasTable(DonationTables::DONATION));
    }

    public function testATableAlreadyThereIsLeftAsItIs(): void
    {
        $schema = DonationTables::configure(Schema::editor()->create());
        $donation = $schema->getTable(DonationTables::DONATION);

        self::assertSame($donation, DonationTables::configure($schema)->getTable(DonationTables::DONATION));
        self::assertCount(2, DonationTables::configure($schema)->getTables());
    }
}
