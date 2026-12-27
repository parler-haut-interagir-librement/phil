<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\PaymentPlanTables;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\SchemaListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The order numbers compare byte by byte: `utf8mb4_bin` on MySQL and MariaDB, the default collation, which already does,
 * elsewhere.
 */
#[CoversClass(PaymentPlanTables::class)]
#[CoversClass(SchemaListener::class)]
final class PaymentPlanTablesCollationTest extends TestCase
{
    public function testTheKeysAreBinaryOnMySqlAndMariaDb(): void
    {
        $expected = [
            PaymentPlanTables::PLAN => ['order_number'],
            PaymentPlanTables::INSTALMENT => ['order_number'],
        ];

        foreach ([new MySQLPlatform(), new MariaDBPlatform()] as $platform) {
            $schema = PaymentPlanTables::configure(Schema::editor()->create(), $platform);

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

            new SchemaListener($connection)->postGenerateSchema($event);

            self::assertSame($collation, $event->getSchema()->getTable(PaymentPlanTables::INSTALMENT)->getColumn('order_number')->getCollation(), $version);
        }
    }

    public function testTheKeysKeepTheDefaultCollationElsewhere(): void
    {
        foreach ([new PostgreSQLPlatform(), new SQLitePlatform(), null] as $platform) {
            foreach (PaymentPlanTables::configure(Schema::editor()->create(), $platform)->getTables() as $table) {
                foreach ($table->getColumns() as $column) {
                    self::assertNull($column->getCollation(), $column->getObjectName()->toString());
                    self::assertNull($column->getCharset(), $column->getObjectName()->toString());
                }
            }
        }
    }
}
