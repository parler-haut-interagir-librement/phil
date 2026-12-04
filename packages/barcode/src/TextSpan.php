<?php

declare(strict_types=1);

namespace Phil\Barcode;

/**
 * A piece of a code's legend and where it goes: centred on a position counted in modules from the first bar — a
 * negative one sits in the left quiet zone — under the bars, or over them for the `ISBN` line of a book.
 */
final readonly class TextSpan
{
    public function __construct(
        public string $text,
        public float $center,
        public bool $above = false,
    ) {
    }
}
