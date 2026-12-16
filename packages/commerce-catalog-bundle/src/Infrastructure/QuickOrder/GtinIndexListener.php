<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Infrastructure\QuickOrder;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductCode;

/**
 * Keeps `DbalGtinIndex` in step with the products the ORM writes, inside the same flush, and adds its table to the
 * schema the ORM generates for its connection: `doctrine:migrations:diff` writes the migration that creates it.
 */
final readonly class GtinIndexListener
{
    public function __construct(
        private DbalGtinIndex $index,
        private Connection $connection,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $event->setSchema(DbalGtinIndex::configure($event->getSchema(), $this->connection->getDatabasePlatform()));
    }

    public function postPersist(PostPersistEventArgs $event): void
    {
        $this->indexed($event->getObject());
    }

    public function postUpdate(PostUpdateEventArgs $event): void
    {
        $this->indexed($event->getObject());
    }

    public function postRemove(PostRemoveEventArgs $event): void
    {
        $product = $event->getObject();

        if ($product instanceof Product) {
            $this->index->forget($product->sku);
        }
    }

    private function indexed(object $product): void
    {
        if ($product instanceof Product) {
            $this->index->index($product->sku, $product->attributes(), array_map(static fn (ProductCode $code): string => $code->text, $product->codes()));
        }
    }
}
