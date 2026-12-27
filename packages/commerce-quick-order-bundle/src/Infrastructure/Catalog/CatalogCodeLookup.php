<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Infrastructure\Catalog;

use Override;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gtin;
use Phil\Barcode\Isbn;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceQuickOrderBundle\Application\Port\CodeLookup;
use Phil\CommerceQuickOrderBundle\Application\Port\GtinIndex;

/**
 * Looks a code up in the catalogue: a product's SKU as typed, then in capitals, then a GTIN or an ISBN, spaces and
 * hyphens ignored, through the GTIN index when the application gives one. A SKU wins over a GTIN, so that a SKU made
 * of digits is never read as a barcode.
 */
final readonly class CatalogCodeLookup implements CodeLookup
{
    public function __construct(
        private ProductRepository $products,
        private ?GtinIndex $gtins = null,
    ) {
    }

    #[Override]
    public function candidatesFor(string $code): array
    {
        foreach (array_unique([$code, strtoupper($code)]) as $sku) {
            if ($this->products->find($sku) instanceof Product) {
                return [SellableReference::of(ProductSellables::TYPE, $sku)];
            }
        }

        $gtin = $this->gtinOf($code);

        if (!$gtin instanceof Gtin || !$this->gtins instanceof GtinIndex) {
            return [];
        }

        return array_map(static fn (string $sku): SellableReference => SellableReference::of(ProductSellables::TYPE, $sku), $this->gtins->skusOf($gtin));
    }

    private function gtinOf(string $code): ?Gtin
    {
        try {
            return Gtin::fromString(str_replace(['-', ' '], '', $code));
        } catch (InvalidBarcode) {
            // It may still be an ISBN-10, which is not a GTIN as written.
        }

        try {
            return Isbn::fromString($code)->toGtin();
        } catch (InvalidBarcode) {
            return null;
        }
    }
}
