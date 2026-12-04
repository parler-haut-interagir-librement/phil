<?php

declare(strict_types=1);

namespace Phil\Barcode\Scanner;

use Phil\Barcode\Gs1\ElementString;
use Phil\Barcode\Gtin;
use Phil\Barcode\Isbn;
use Phil\Barcode\Symbology;

/**
 * What a scanner read: the text as it arrived, the code without the scanner's prefix, suffix and symbology
 * identifier, the symbology it came from, and what the code means — a GTIN, an ISBN, GS1 elements — when it means
 * one of them.
 */
final readonly class Scan
{
    /**
     * @param string         $raw        the text as the scanner typed it
     * @param string         $code       the code, the group separator standing for FNC1
     * @param Symbology|null $symbology  the symbology, null for a two-dimensional code — a QR code or a Data Matrix
     * @param string|null    $identifier the symbology identifier the scanner sent, `]E0` or `]C1`, null without
     */
    public function __construct(
        public string $raw,
        public string $code,
        public ?Symbology $symbology,
        public ?string $identifier = null,
        public ?Gtin $gtin = null,
        public ?Isbn $isbn = null,
        public ?ElementString $elements = null,
    ) {
    }
}
