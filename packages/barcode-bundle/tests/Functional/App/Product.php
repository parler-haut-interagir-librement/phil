<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Functional\App;

use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Code128;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gs1;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gtin;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Upc;
use Symfony\Component\Validator\Constraints\Isbn;

/**
 * An article of the catalogue, its codes checked by the bundle's constraints and Symfony's `Isbn`.
 */
final class Product
{
    public function __construct(
        #[Gtin]
        public string $gtin = '4006381333931',
        #[Upc]
        public string $upc = '036000291452',
        #[Code128(maxLength: 10)]
        public string $sku = 'PHIL-42',
        #[Gs1(required: ['01'])]
        public string $label = '(01)09506000134352(10)LOT7',
        #[Isbn]
        public string $isbn = '978-0-306-40615-7',
    ) {
    }
}
