<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\PressKitBundle\Infrastructure\Doctrine\PressKitSchemaListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PressKitSchemaListener::class)]
final class PressKitSchemaListenerTest extends TestCase
{
    public function testTheTableJoinsTheSchemaOfItsConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new PressKitSchemaListener($connection, 'app_press_')->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('app_press_kit'));
    }

    public function testTheDefaultPrefix(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new PressKitSchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('phil_press_kit_kit'));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new PressKitSchemaListener($connection)->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
