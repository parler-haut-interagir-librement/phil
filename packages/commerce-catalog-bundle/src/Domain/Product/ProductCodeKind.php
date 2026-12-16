<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\Product;

/**
 * The trade codes a product is known by besides its SKU, each a GTIN read by `phil/barcode`: one of each at most.
 */
enum ProductCodeKind: string
{
    /** An EAN-13 or EAN-8, printed in most of the world. */
    case Ean = 'ean';

    /** A UPC-A, or the UPC-E printed small, in North America. */
    case Upc = 'upc';

    /** A book's ISBN, its ISBN-13 the EAN-13 printed on the cover. */
    case Isbn = 'isbn';
}
