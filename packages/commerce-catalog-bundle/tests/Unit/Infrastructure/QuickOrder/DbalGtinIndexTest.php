<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Infrastructure\QuickOrder;

use Override;
use Phil\Barcode\Gtin;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\DbalGtinIndex;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\GtinIndexListener;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\RebuildGtinIndexCommand;
use Phil\CommerceCatalogBundle\Tests\Unit\Support\GtinIndexTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DbalGtinIndex::class)]
#[CoversClass(GtinIndexListener::class)]
#[CoversClass(RebuildGtinIndexCommand::class)]
final class DbalGtinIndexTest extends GtinIndexTestCase
{
    /**
     * Only SQLite keeps attributes that are not JSON: MySQL and PostgreSQL refuse them in a JSON column.
     */
    public function testAProductWhoseAttributesAreNotJsonIsLeftOutOfTheRebuild(): void
    {
        $this->store('DICE', ['gtin' => self::EAN]);
        $this->store('CUBE', ['gtin' => self::UPC]);
        $this->connection->update('phil_commerce_catalog_product', ['attributes' => 'not json'], ['sku' => 'CUBE']);

        self::assertSame(1, $this->index->rebuild());
        self::assertSame([], $this->index->skusOf(Gtin::fromString(self::UPC)));
    }

    #[Override]
    protected function url(): string
    {
        return 'sqlite:///:memory:';
    }
}
