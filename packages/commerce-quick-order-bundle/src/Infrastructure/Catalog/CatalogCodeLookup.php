<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Infrastructure\Catalog;

use Override;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gtin;
use Phil\Barcode\Isbn;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceQuickOrderBundle\Application\Port\BuyerAdmission;
use Phil\CommerceQuickOrderBundle\Application\Port\CodeLookup;
use Phil\CommerceQuickOrderBundle\Application\Port\GtinIndex;

/**
 * Looks a code up in the catalogue: a product's SKU as typed, then in capitals, then a GTIN or an ISBN, spaces and
 * hyphens ignored, through the GTIN index when the application gives one. A SKU wins over a GTIN, so that a SKU made
 * of digits is never read as a barcode.
 *
 * A product reserved to others is passed over as if it did not exist: the search goes on, so that its SKU never hides
 * the product an unknown code would have found.
 */
final readonly class CatalogCodeLookup implements CodeLookup
{
    public function __construct(
        private ProductRepository $products,
        private BuyerAdmission $admission,
        private ?GtinIndex $gtins = null,
    ) {
    }

    #[Override]
    public function candidatesFor(string $code, Order $cart): array
    {
        foreach (array_unique([$code, strtoupper($code)]) as $sku) {
            if (!$this->products->find($sku) instanceof Product) {
                continue;
            }

            $reference = SellableReference::of(ProductSellables::TYPE, $sku);

            if ($this->admission->admits($reference, $cart)) {
                return [$reference];
            }
        }

        $gtin = $this->gtinOf($code);

        if (!$gtin instanceof Gtin || !$this->gtins instanceof GtinIndex) {
            return [];
        }

        $references = array_map(static fn (string $sku): SellableReference => SellableReference::of(ProductSellables::TYPE, $sku), $this->gtins->skusOf($gtin));

        return array_values(array_filter($references, fn (SellableReference $reference): bool => $this->admission->admits($reference, $cart)));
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
