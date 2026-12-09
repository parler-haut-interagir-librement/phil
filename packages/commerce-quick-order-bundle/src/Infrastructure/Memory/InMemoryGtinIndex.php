<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Infrastructure\Memory;

use Override;
use Phil\Barcode\Gtin;
use Phil\CommerceQuickOrderBundle\Application\Port\GtinIndex;

/**
 * The GTINs of the catalogue held in memory, keyed by their fourteen digits so that an EAN-13, its UPC-A and the
 * ISBN printed as it find the same products.
 */
final class InMemoryGtinIndex implements GtinIndex
{
    /** @var array<string, list<string>> SKUs by GTIN-14 */
    private array $skus = [];

    public function index(Gtin $gtin, string $sku): void
    {
        if (!\in_array($sku, $this->skus[$gtin->value] ?? [], true)) {
            $this->skus[$gtin->value][] = $sku;
        }
    }

    #[Override]
    public function skusOf(Gtin $gtin): array
    {
        return $this->skus[$gtin->value] ?? [];
    }
}
