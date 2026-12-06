<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustSchemaListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustSchemaListener::class)]
final class TrustSchemaListenerTest extends TestCase
{
    public function testTheTablesJoinTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new TrustSchemaListener($connection, 'app_trust_')->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('app_trust_member'));
        self::assertTrue($event->getSchema()->hasTable('app_trust_pseudonym'));
    }

    public function testTheDefaultPrefix(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new TrustSchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('phil_trust_member'));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new TrustSchemaListener($connection)->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
