<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Pdf;

/**
 * A PDF name, `/Type`, decoded: its value has no slash and no `#xx` escape.
 *
 * @internal
 */
final readonly class Name
{
    public function __construct(
        public string $value,
    ) {
    }
}
