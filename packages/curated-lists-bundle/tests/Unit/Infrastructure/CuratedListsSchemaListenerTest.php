<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use Phil\CuratedListsBundle\Infrastructure\Doctrine\CuratedListsSchemaListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CuratedListsSchemaListener::class)]
final class CuratedListsSchemaListenerTest extends TestCase
{
    public function testTheTablesJoinTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new CuratedListsSchemaListener($connection, new DbalCuratedListsStore($connection, 'club_list'))->postGenerateSchema($event);

        foreach (['club_list', 'club_list_collaborator', 'club_list_entry', 'club_list_owner'] as $table) {
            self::assertTrue($event->getSchema()->hasTable($table), $table);
        }
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new CuratedListsSchemaListener($connection, new DbalCuratedListsStore($connection))->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
