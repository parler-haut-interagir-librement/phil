<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Contract;

use Phil\DirectoryBundle\Domain\Exception\ListingRefused;

/**
 * The prices of a listing, in their order, between the arrays it stores and the objects a page reads.
 */
interface GenrePrices
{
    /**
     * @param array<array-key, mixed> $prices
     *
     * @return list<array<string, mixed>>
     *
     * @throws ListingRefused when one cannot be read
     */
    public function stored(array $prices): array;

    /**
     * @param array<array-key, mixed> $prices
     *
     * @return list<object>
     *
     * @throws ListingRefused when one cannot be read
     */
    public function read(array $prices): array;
}
