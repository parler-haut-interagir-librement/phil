<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

/**
 * A photo as a page shows it: its address, and its size in pixels when it is known, which keeps the page from moving
 * while it loads.
 */
final readonly class PhotoImage
{
    public function __construct(
        public string $url,
        public ?int $width = null,
        public ?int $height = null,
    ) {
    }
}
