<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Contract;

use Phil\DirectoryBundle\Domain\Exception\ListingRefused;

/**
 * The opening hours of a listing, between the array it stores and the object a page and a form read.
 */
interface GenreHours
{
    /**
     * @param array<array-key, mixed> $hours
     *
     * @return array<string, mixed>
     *
     * @throws ListingRefused when they cannot be read
     */
    public function stored(array $hours): array;

    /**
     * @param array<array-key, mixed> $hours
     *
     * @throws ListingRefused when they cannot be read
     */
    public function read(array $hours): object;
}
