<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Contract;

use Phil\DigitalDownloads\Product;

/**
 * The application's products, as it describes them now: their files, their formats, and whether they are stamped.
 */
interface Catalog
{
    public function product(string $id): ?Product;
}
