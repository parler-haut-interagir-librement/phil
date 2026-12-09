<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Pdf;

/**
 * A reference to an indirect object, `12 0 R`.
 *
 * @internal
 */
final readonly class Reference
{
    public function __construct(
        public int $number,
        public int $generation,
    ) {
    }
}
