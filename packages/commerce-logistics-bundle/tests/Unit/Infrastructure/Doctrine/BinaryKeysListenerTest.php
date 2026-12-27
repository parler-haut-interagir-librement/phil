<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Unit\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\CommerceLogisticsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The schema the ORM generates: the identifiers in `utf8mb4_bin` on MySQL and MariaDB, the default collation on SQLite;
 * PostgreSQL, whose schema tool reads the server, is tested in the Integration suite.
 */
#[CoversClass(BinaryKeysListener::class)]
final class BinaryKeysListenerTest extends TestCase
{
    public function testTheIdentifiersAreBinaryOnMySqlAndMariaDb(): void
    {
        foreach (['8.4.0', '11.4.0-MariaDB'] as $version) {
            self::assertSame([
                'phil_commerce_logistics_cost_entry' => ['owner', 'reference'],
                'phil_commerce_logistics_cost_layer' => ['owner', 'reference'],
                'phil_commerce_logistics_document' => ['order_number'],
                'phil_commerce_logistics_line_cancellation' => ['order_number'],
                'phil_commerce_logistics_print_job' => ['order_number'],
                'phil_commerce_logistics_reservation' => ['order_number'],
                'phil_commerce_logistics_serial_number' => ['order_number'],
                'phil_commerce_logistics_shipment' => ['forced_by', 'order_number'],
                'phil_commerce_logistics_shipping_cost' => ['order_number'],
                'phil_commerce_logistics_stock_movement' => ['reference'],
                'phil_commerce_logistics_wave_order' => ['order_number'],
            ], $this->binaryColumns($this->schema(DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => $version]))), $version);
        }
    }

    public function testTheIdentifiersKeepTheDefaultCollationElsewhere(): void
    {
        foreach ([DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])] as $connection) {
            foreach ($this->schema($connection)->getTables() as $table) {
                foreach ($table->getColumns() as $column) {
                    self::assertNull($column->getCollation(), $column->getObjectName()->toString());
                }
            }
        }
    }

    private function schema(Connection $connection): Schema
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($connection, $config);
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());

        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    /**
     * @return array<string, list<string>>
     */
    private function binaryColumns(Schema $schema): array
    {
        $binary = [];

        foreach ($schema->getTables() as $table) {
            $columns = [];

            foreach ($table->getColumns() as $column) {
                if ('utf8mb4_bin' === $column->getCollation()) {
                    self::assertSame('utf8mb4', $column->getCharset());
                    $columns[] = $column->getObjectName()->toString();
                }
            }

            sort($columns);
            if ([] !== $columns) {
                $binary[$table->getObjectName()->toString()] = $columns;
            }
        }

        ksort($binary);

        return $binary;
    }
}
