<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Application\Port;

use Phil\Barcode\Gtin;

/**
 * Finds the products printed with a GTIN — an EAN, a UPC, the EAN-13 of an ISBN —, for `CatalogCodeLookup`. The
 * application gives it from wherever its catalogue keeps the codes; `Infrastructure\Memory\InMemoryGtinIndex` holds
 * them in memory.
 */
interface GtinIndex
{
    /**
     * @return list<string> the SKUs of the products printed with it
     */
    public function skusOf(Gtin $gtin): array;
}
