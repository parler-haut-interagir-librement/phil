<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Exception;

use RuntimeException;

/**
 * The bytes given are not a PDF the watermarker can stamp: not a PDF, damaged, encrypted, or written with a filter it
 * does not read. Nothing was stamped.
 */
final class UnreadablePdf extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self('The PDF cannot be stamped: '.$reason);
    }
}
