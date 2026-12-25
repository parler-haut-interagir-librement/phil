<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application\Contract;

use Phil\ClassifiedsBundle\Application\PhotoImage;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;

/**
 * Where the photos of the ads are kept. What a visitor receives holds none of the metadata of the file sent: a photo
 * taken at home carries its position.
 */
interface PhotoStore
{
    /**
     * Keeps the image at the path, already checked.
     *
     * @return string the identifier of the photo, of at most 64 ASCII characters
     *
     * @throws InvalidAd when the store refuses the image
     */
    public function add(string $path): string;

    /**
     * Deletes the photos; one already gone is left out.
     */
    public function remove(string ...$ids): void;

    /**
     * The photos as visitors receive them, by identifier; one that is gone is left out.
     *
     * @return array<string, PhotoImage>
     */
    public function images(string ...$ids): array;
}
