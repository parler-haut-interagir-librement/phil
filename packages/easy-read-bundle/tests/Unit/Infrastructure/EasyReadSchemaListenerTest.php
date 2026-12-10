<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\EasyReadBundle\Infrastructure\Doctrine\EasyReadSchemaListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EasyReadSchemaListener::class)]
final class EasyReadSchemaListenerTest extends TestCase
{
    public function testTheTablesJoinTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new EasyReadSchemaListener($connection, 'app_read_')->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('app_read_version'));
        self::assertTrue($event->getSchema()->hasTable('app_read_review'));
    }

    public function testTheDefaultPrefix(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new EasyReadSchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('phil_easy_read_version'));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new EasyReadSchemaListener($connection)->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
