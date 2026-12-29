<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Infrastructure\Doctrine;

use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\CommerceBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\AdjustmentsType;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\OrderLinesType;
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
                'phil_commerce_channel' => [],
                'phil_commerce_deferred_sale' => ['order_number'],
                'phil_commerce_order' => ['customer', 'number'],
                'phil_commerce_order_change' => ['confirmed_by', 'order_number', 'prepared_by'],
                'phil_commerce_order_state_change' => ['actor', 'order_number'],
                'phil_commerce_payment' => ['charge_key', 'external_reference', 'method', 'order_number'],
                'phil_commerce_payment_link' => ['order_number'],
                'phil_commerce_quote' => ['customer', 'order_number'],
                'phil_commerce_receipt' => ['order_number'],
                'phil_commerce_refund' => ['executed_by', 'granted_by', 'order_number'],
                'phil_commerce_wish_list' => ['id', 'owner'],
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
        $types = new DbalConfiguration()->getTypeProvider();
        self::assertInstanceOf(TypeRegistry::class, $types);

        foreach ([OrderLinesType::NAME => OrderLinesType::class, AdjustmentsType::NAME => AdjustmentsType::class] as $name => $type) {
            if (!$types->has($name)) {
                $types->register($name, $type);
            }
        }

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
            $binary[$table->getObjectName()->toString()] = $columns;
        }

        ksort($binary);

        return $binary;
    }
}
