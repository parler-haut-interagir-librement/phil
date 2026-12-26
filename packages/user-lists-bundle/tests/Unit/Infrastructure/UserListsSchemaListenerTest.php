<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\UserLists\Dbal\DbalUserListsStore;
use Phil\UserListsBundle\Infrastructure\Doctrine\UserListsSchemaListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserListsSchemaListener::class)]
final class UserListsSchemaListenerTest extends TestCase
{
    public function testTheTablesJoinTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new UserListsSchemaListener($connection, new DbalUserListsStore($connection, 'club_list'))->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('club_list'));
        self::assertTrue($event->getSchema()->hasTable('club_list_member'));
        self::assertTrue($event->getSchema()->hasTable('club_list_owner'));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new UserListsSchemaListener($connection, new DbalUserListsStore($connection))->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
