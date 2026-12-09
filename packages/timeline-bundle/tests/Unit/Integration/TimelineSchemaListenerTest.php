<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\TimelineBundle\Integration\Doctrine\TimelineSchemaListener;
use Phil\TimelineBundle\Integration\Doctrine\TimelineTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimelineSchemaListener::class)]
#[CoversClass(TimelineTables::class)]
final class TimelineSchemaListenerTest extends TestCase
{
    public function testTheTableJoinsTheSchemaOfItsConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new TimelineSchemaListener($connection, 'app_')->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('app_entry'));
    }

    public function testTheDefaultPrefix(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new TimelineSchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('phil_timeline_entry'));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new TimelineSchemaListener($connection)->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    public function testKeysCompareByteByByteOnMySql(): void
    {
        $sql = implode("\n", TimelineTables::configure($this->emptySchema(), platform: new MySQLPlatform())->toSql(new MySQLPlatform()));

        self::assertStringContainsString('timeline VARCHAR(64) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_bin`', $sql);
        self::assertStringContainsString('id VARCHAR(64) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_bin`', $sql);
        self::assertStringNotContainsString('title VARCHAR(200) CHARACTER SET', $sql);
        self::assertStringContainsString('INDEX phil_timeline_entry_order (timeline, sort_key)', $sql);
        self::assertStringContainsString('PRIMARY KEY (timeline, id)', $sql);
        self::assertStringContainsString('date VARCHAR(19) NOT NULL', $sql);
        self::assertStringContainsString('end_date VARCHAR(19) DEFAULT NULL', $sql);
        self::assertStringContainsString('sort_key BIGINT NOT NULL', $sql);
        self::assertStringContainsString('summary LONGTEXT DEFAULT NULL', $sql);
        self::assertStringContainsString('latitude DOUBLE PRECISION DEFAULT NULL', $sql);
        self::assertStringNotContainsString('CHARACTER SET', implode("\n", TimelineTables::configure($this->emptySchema())->toSql(new MySQLPlatform())));
    }

    private function emptySchema(): Schema
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->createSchemaManager()->introspectSchema();
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
