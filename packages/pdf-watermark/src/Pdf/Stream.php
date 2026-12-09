<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Pdf;

/**
 * A stream object: its dictionary and its bytes as the file holds them, still encoded.
 *
 * @internal
 */
final readonly class Stream
{
    public function __construct(
        public Dictionary $dictionary,
        public string $data,
    ) {
    }
}
