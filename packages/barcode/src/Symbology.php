<?php

declare(strict_types=1);

namespace Phil\Barcode;

/**
 * The linear symbologies the package reads and draws, with what their standards ask of a printed code: the light
 * margin on each side and the least module width and bar height.
 */
enum Symbology: string
{
    case Ean13 = 'ean13';
    case Ean8 = 'ean8';
    case UpcA = 'upca';
    case UpcE = 'upce';
    /** An ISBN-10 printed as the EAN-13 of its ISBN-13, the ISBN-10 entered kept over the bars. */
    case Isbn10 = 'isbn10';
    /** An ISBN-13 printed as an EAN-13, `ISBN` and its digits over the bars. */
    case Isbn13 = 'isbn13';
    case Code128 = 'code128';
    case Gs1128 = 'gs1-128';

    /**
     * The name people know it by.
     */
    public function label(): string
    {
        return match ($this) {
            self::Ean13 => 'EAN-13',
            self::Ean8 => 'EAN-8',
            self::UpcA => 'UPC-A',
            self::UpcE => 'UPC-E',
            self::Isbn10 => 'ISBN-10',
            self::Isbn13 => 'ISBN-13',
            self::Code128 => 'Code 128',
            self::Gs1128 => 'GS1-128',
        };
    }

    /**
     * Whether it is one of the EAN/UPC family, drawn with guard bars and its digits in groups.
     */
    public function isEanUpc(): bool
    {
        return self::Code128 !== $this && self::Gs1128 !== $this;
    }

    /**
     * The light margin the standard asks on the left and on the right, in modules: 11 and 7 for an EAN-13, 7 and 7
     * for an EAN-8, 9 and 9 for a UPC-A, 9 and 7 for a UPC-E, 10 and 10 for Code 128 and GS1-128.
     *
     * @return array{int, int}
     */
    public function quietZone(): array
    {
        return match ($this) {
            self::Ean13, self::Isbn10, self::Isbn13 => [11, 7],
            self::Ean8 => [7, 7],
            self::UpcA => [9, 9],
            self::UpcE => [9, 7],
            self::Code128, self::Gs1128 => [10, 10],
        };
    }

    /**
     * The narrowest module a scanner at a till is sure to read, in millimetres: 80 % of the nominal 0.33 mm for the
     * EAN/UPC family, 0.25 mm for GS1-128 and 0.19 mm for Code 128.
     */
    public function minimumModuleWidth(): float
    {
        return match ($this) {
            self::Code128 => 0.19,
            self::Gs1128 => 0.25,
            default => 0.264,
        };
    }

    /**
     * The least height of the bars, in millimetres, for a module of `$moduleWidth` millimetres and a symbol of
     * `$modules` modules: the EAN/UPC family keeps its nominal proportions — 69.24 modules, 55.24 for an EAN-8 —
     * since GS1 discourages shortened bars; Code 128 and GS1-128 ask 15 % of the symbol's width, quiet zones
     * included, and 6.35 mm at least.
     */
    public function minimumBarHeight(float $moduleWidth, int $modules): float
    {
        return match ($this) {
            self::Ean8 => 55.24 * $moduleWidth,
            self::Code128, self::Gs1128 => max(6.35, 0.15 * $moduleWidth * ($modules + 20)),
            default => 69.24 * $moduleWidth,
        };
    }
}
