<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoSchemaListener;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The keys of the venues, events and participants compare byte by byte: `utf8mb4_bin` on MySQL and MariaDB, the default collation, which already does,
 * elsewhere.
 */
#[CoversClass(AccessibilityInfoTables::class)]
#[CoversClass(AccessibilityInfoSchemaListener::class)]
final class AccessibilityInfoTablesCollationTest extends TestCase
{
    public function testTheKeysAreBinaryOnMySqlAndMariaDb(): void
    {
        $expected = [
            AccessibilityInfoTables::INFOS => ['info_key'],
            AccessibilityInfoTables::ACCESS_NEEDS => ['info_key', 'participant'],
        ];

        foreach ([new MySQLPlatform(), new MariaDBPlatform()] as $platform) {
            $schema = AccessibilityInfoTables::configure(Schema::editor()->create(), $platform);

            foreach ($expected as $table => $keys) {
                $binary = [];

                foreach ($schema->getTable($table)->getColumns() as $column) {
                    if ('utf8mb4_bin' === $column->getCollation()) {
                        self::assertSame('utf8mb4', $column->getCharset());
                        $binary[] = $column->getObjectName()->toString();
                    }
                }

                self::assertSame($keys, $binary, $table);
            }
        }
    }

    /**
     * The listener gives `configure()` the platform of its connection, read from its version without a server.
     */
    public function testTheListenerMakesTheKeysBinaryOnMySql(): void
    {
        foreach ([['pdo_mysql', '8.4.0', 'utf8mb4_bin'], ['pdo_mysql', '11.8.0-MariaDB', 'utf8mb4_bin'], ['pdo_pgsql', '17.0', null]] as [$driver, $version, $collation]) {
            $connection = DriverManager::getConnection(['driver' => $driver, 'serverVersion' => $version]);
            $entityManager = self::createStub(EntityManagerInterface::class);
            $entityManager->method('getConnection')->willReturn($connection);
            $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());

            new AccessibilityInfoSchemaListener($connection)->postGenerateSchema($event);

            self::assertSame($collation, $event->getSchema()->getTable(AccessibilityInfoTables::ACCESS_NEEDS)->getColumn('participant')->getCollation(), $version);
        }
    }

    public function testTheKeysKeepTheDefaultCollationElsewhere(): void
    {
        foreach ([new PostgreSQLPlatform(), new SQLitePlatform(), null] as $platform) {
            foreach (AccessibilityInfoTables::configure(Schema::editor()->create(), $platform)->getTables() as $table) {
                foreach ($table->getColumns() as $column) {
                    self::assertNull($column->getCollation(), $column->getObjectName()->toString());
                    self::assertNull($column->getCharset(), $column->getObjectName()->toString());
                }
            }
        }
    }
}
